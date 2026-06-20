<?php

namespace App\Services\Client;

use App\Http\Resources\Client\ClientAccountResource;
use App\Http\Resources\Client\ClientDeviceResource;
use App\Http\Resources\Client\ClientSubscriptionResource;
use App\Models\ClientAccount;
use App\Models\ClientDevice;
use App\Models\Plan;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ClientProfileService
{
    public function __construct(private readonly ClientDeviceService $deviceService)
    {
    }

    public function ensureAccount(User $user): ClientAccount
    {
        $account = ClientAccount::query()->where('user_id', $user->id)->first();
        if ($account) {
            return $account;
        }

        $isAnonymous = str_ends_with($user->email, '@client.local');

        return ClientAccount::query()->create([
            'user_id' => $user->id,
            'account_type' => $isAnonymous ? ClientAccount::TYPE_ANONYMOUS : ClientAccount::TYPE_PROTECTED,
            'anonymous_id' => (string) Str::uuid(),
            'email_bound_at' => $isAnonymous ? null : time(),
            'password_set_at' => $isAnonymous ? null : time(),
        ]);
    }

    public function account(User $user, ClientAccount $account): array
    {
        return ClientAccountResource::make([
            'user' => $user,
            'account' => $account,
        ])->resolve();
    }

    public function subscription(User $user): ?array
    {
        $plan = $user->plan_id ? Plan::query()->find($user->plan_id) : null;
        $traffic = app(UserService::class)->getUserTrafficInfo($user);
        $status = $this->subscriptionStatus($user, $traffic);

        if ($status === 'none') {
            return null;
        }

        return ClientSubscriptionResource::make([
            'user' => $user,
            'plan' => $plan,
            'traffic' => $traffic,
            'status' => $status,
            'device_used' => $this->deviceService->activeCount($user),
            'warnings' => $this->warnings($status),
        ])->resolve();
    }

    public function me(User $user, Request $request): array
    {
        $account = $this->ensureAccount($user);
        $device = $this->currentDevice($user, $request);

        return [
            'account' => $this->account($user, $account),
            'device' => $device ? ClientDeviceResource::make($device)->resolve() : null,
            'subscription' => $this->subscription($user),
            'home_state' => $this->homeState($user, $account),
            'warnings' => [],
        ];
    }

    public function homeState(User $user, ?ClientAccount $account = null): string
    {
        $account ??= $this->ensureAccount($user);
        $subscription = $this->subscription($user);

        if (!$subscription) {
            return 'no_plan';
        }
        if ($subscription['status'] !== 'active') {
            return $subscription['status'];
        }

        return $account->password_set_at ? 'ready' : 'unprotected';
    }

    public function configFor(array $deviceData): array
    {
        $platform = $deviceData['platform'] ?? null;

        return [
            'default_connection_mode' => 'proxy',
            'supports_tun' => in_array($platform, ['windows', 'macos'], true),
        ];
    }

    private function currentDevice(User $user, Request $request): ?ClientDevice
    {
        $deviceId = $request->header('X-Device-Id');
        if (!$deviceId) {
            return null;
        }

        $device = ClientDevice::query()
            ->where('user_id', $user->id)
            ->where('device_key_hash', $this->deviceService->hashDeviceKey($deviceId))
            ->whereNull('revoked_at')
            ->first();

        if ($device) {
            $device->setAttribute('is_current', true);
        }

        return $device;
    }

    private function subscriptionStatus(User $user, array $traffic): string
    {
        if ($user->banned) {
            return 'suspended';
        }
        if (!$user->plan_id) {
            return 'none';
        }
        if ($user->expired_at !== null && $user->expired_at !== 0 && $user->expired_at <= time()) {
            return 'expired';
        }
        if (($traffic['total_available'] ?? 0) > 0 && ($traffic['remaining'] ?? 0) <= 0) {
            return 'traffic_exhausted';
        }

        return 'active';
    }

    private function warnings(string $status): array
    {
        return match ($status) {
            'expired' => ['plan_expired'],
            'traffic_exhausted' => ['traffic_exhausted'],
            'suspended' => ['account_suspended'],
            default => [],
        };
    }
}
