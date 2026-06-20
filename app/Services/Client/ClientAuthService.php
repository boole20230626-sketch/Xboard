<?php

namespace App\Services\Client;

use App\Exceptions\ClientApiException;
use App\Jobs\SendEmailJob;
use App\Models\ClientAccount;
use App\Models\ClientDevice;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\UserService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ClientAuthService
{
    public function __construct(
        private readonly ClientDeviceService $deviceService,
        private readonly ClientProfileService $profileService,
        private readonly LoginService $loginService,
    ) {
    }

    public function bootstrap(?string $bearerToken, array $deviceData): array
    {
        $accessToken = null;
        if ($bearerToken) {
            $accessToken = PersonalAccessToken::findToken($bearerToken);
            if (!$accessToken || !$accessToken->tokenable instanceof User) {
                throw new ClientApiException('TOKEN_INVALID', '登录已失效，请重新登录', 401);
            }
        }

        return DB::transaction(function () use ($accessToken, $deviceData) {
            $authToken = null;
            $tokenId = $accessToken?->id;
            $user = $accessToken?->tokenable instanceof User ? $accessToken->tokenable : null;

            if (!$user) {
                [$user, $account] = $this->createAnonymousAccount();
                $issued = $this->issueToken($user, $deviceData);
                $authToken = $issued['auth_token'];
                $tokenId = $issued['token_id'];
            } else {
                $account = $this->profileService->ensureAccount($user);
            }

            $device = $this->deviceService->register($user, $deviceData, $tokenId);
            if (!$account->created_device_id) {
                $account->created_device_id = $device->id;
                $account->save();
            }

            return $this->bootstrapPayload($user, $account, $device, $authToken, $deviceData);
        });
    }

    public function loginPassword(string $email, string $password, array $deviceData): array
    {
        [$success, $result] = $this->loginService->login($email, $password);
        if (!$success) {
            throw new ClientApiException('AUTH_FAILED', $result[1] ?? '邮箱或密码错误', $result[0] ?? 400);
        }

        /** @var User $user */
        $user = $result;
        if (!$this->deviceService->canRegister($user, $deviceData['device_id'])) {
            throw new ClientApiException('DEVICE_LIMIT_EXCEEDED', '设备数量已满', 409, [
                'device_limit' => $user->device_limit,
                'device_used' => $this->deviceService->activeCount($user),
                'devices' => \App\Http\Resources\Client\ClientDeviceResource::collection($this->deviceService->listForUser($user))->resolve(),
            ]);
        }

        return DB::transaction(function () use ($user, $deviceData) {
            $account = $this->profileService->ensureAccount($user);
            $issued = $this->issueToken($user, $deviceData);
            $device = $this->deviceService->register($user, $deviceData, $issued['token_id']);

            return $this->bootstrapPayload($user, $account, $device, $issued['auth_token'], $deviceData);
        });
    }

    public function sendEmailCode(string $email, string $scene): array
    {
        $email = strtolower(trim($email));
        $lastKey = $this->emailCodeKey('last', $scene, $email);
        $hourKey = $this->emailCodeKey('hour', $scene, $email);

        if (Cache::get($lastKey)) {
            throw new ClientApiException('EMAIL_CODE_TOO_FREQUENT', '验证码发送过于频繁，请稍后再试', 429);
        }

        $hourCount = (int) Cache::get($hourKey, 0);
        if ($hourCount >= 5) {
            throw new ClientApiException('EMAIL_CODE_TOO_FREQUENT', '验证码发送次数过多，请稍后再试', 429);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->emailCodeKey('code', $scene, $email), $this->hashSecret($code), 600);
        Cache::put($lastKey, 1, 60);
        Cache::put($hourKey, $hourCount + 1, 3600);

        SendEmailJob::dispatch([
            'email' => $email,
            'subject' => admin_setting('app_name', 'XBoard') . __('Email verification code'),
            'template_name' => 'verify',
            'template_value' => [
                'name' => admin_setting('app_name', 'XBoard'),
                'code' => $code,
                'url' => admin_setting('app_url')
            ]
        ]);

        return ['sent' => true, 'scene' => $scene, 'expires_in' => 600];
    }

    public function bindEmail(User $user, string $email, string $code): array
    {
        $email = strtolower(trim($email));
        if (User::byEmail($email)->where('id', '!=', $user->id)->exists()) {
            throw new ClientApiException('EMAIL_ALREADY_EXISTS', '邮箱已存在，请直接登录或更换邮箱', 409, [
                'action' => 'login_existing_account',
            ]);
        }

        $this->consumeEmailCode($email, 'bind_email', $code);

        return DB::transaction(function () use ($user, $email) {
            $account = $this->profileService->ensureAccount($user);
            $user = User::lockForUpdate()->find($user->id);
            $user->email = $email;
            $user->save();

            $account->account_type = ClientAccount::TYPE_PROTECTED;
            $account->email_bound_at = $account->email_bound_at ?: time();
            $account->save();

            return ['account' => $this->profileService->account($user, $account)];
        });
    }

    public function setPassword(User $user, string $password, ?string $emailCode = null): array
    {
        return DB::transaction(function () use ($user, $password, $emailCode) {
            $account = $this->profileService->ensureAccount($user);
            if (!$account->email_bound_at) {
                throw new ClientApiException('ACCOUNT_UNPROTECTED', '请先绑定邮箱', 409);
            }

            if ($emailCode) {
                $this->consumeEmailCode($user->email, 'bind_email', $emailCode);
            }

            $user = User::lockForUpdate()->find($user->id);
            $user->password = password_hash($password, PASSWORD_DEFAULT);
            $user->password_algo = null;
            $user->password_salt = null;
            $user->save();

            $account->account_type = ClientAccount::TYPE_PROTECTED;
            $account->password_set_at = $account->password_set_at ?: time();
            $account->save();

            return ['account' => $this->profileService->account($user, $account)];
        });
    }

    public function consumeEmailCode(string $email, string $scene, string $code): void
    {
        $email = strtolower(trim($email));
        $key = $this->emailCodeKey('code', $scene, $email);
        $storedHash = Cache::get($key);

        if (!$storedHash || !hash_equals((string) $storedHash, $this->hashSecret($code))) {
            throw new ClientApiException('EMAIL_CODE_INVALID', '验证码错误或已过期', 400);
        }

        Cache::forget($key);
    }

    private function createAnonymousAccount(): array
    {
        do {
            $anonymousId = (string) Str::uuid();
            $email = 'anon_' . str_replace('-', '', $anonymousId) . '@client.local';
        } while (User::byEmail($email)->exists());

        $user = app(UserService::class)->createUser([
            'email' => $email,
            'password' => Str::random(40),
        ]);
        $user->save();

        $account = ClientAccount::query()->create([
            'user_id' => $user->id,
            'account_type' => ClientAccount::TYPE_ANONYMOUS,
            'anonymous_id' => $anonymousId,
        ]);

        return [$user, $account];
    }

    private function issueToken(User $user, array $deviceData): array
    {
        $token = $user->createToken(
            'client-' . ($deviceData['platform'] ?? 'app'),
            ['*'],
            now()->addYear()
        );
        $parts = explode('|', $token->plainTextToken);

        return [
            'auth_token' => 'Bearer ' . ($parts[1] ?? $parts[0]),
            'token_id' => $token->accessToken->id,
        ];
    }

    private function bootstrapPayload(User $user, ClientAccount $account, ClientDevice $device, ?string $authToken, array $deviceData): array
    {
        $device->setAttribute('is_current', true);

        return [
            'auth_token' => $authToken,
            'account' => $this->profileService->account($user, $account),
            'device' => \App\Http\Resources\Client\ClientDeviceResource::make($device)->resolve(),
            'home_state' => $this->profileService->homeState($user, $account),
            'subscription' => $this->profileService->subscription($user),
            'recommended_node' => null,
            'config' => $this->profileService->configFor($deviceData),
        ];
    }

    private function emailCodeKey(string $kind, string $scene, string $email): string
    {
        return "client:email_code:{$kind}:{$scene}:" . sha1($email);
    }

    private function hashSecret(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
