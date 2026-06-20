<?php

namespace App\Services\Client;

use App\Models\ClientDevice;
use App\Models\User;
use Illuminate\Http\Request;

class ClientDeviceService
{
    public function fromRequest(Request $request): array
    {
        $body = $request->input('device', []);

        return [
            'device_id' => $body['device_id'] ?? $request->input('device_id') ?? $request->header('X-Device-Id'),
            'device_name' => $body['device_name'] ?? $request->input('device_name') ?? $request->header('X-Device-Name'),
            'platform' => $body['platform'] ?? $request->input('platform') ?? $request->header('X-Client-Platform'),
            'os_version' => $body['os_version'] ?? $request->input('os_version') ?? $request->header('X-OS-Version'),
            'app_version' => $body['app_version'] ?? $request->input('app_version') ?? $request->header('X-Client-Version'),
            'push_token' => $body['push_token'] ?? $request->input('push_token'),
            'supported_modes' => $body['supported_modes'] ?? $request->input('supported_modes', []),
        ];
    }

    public function register(User $user, array $data, ?int $sanctumTokenId = null): ClientDevice
    {
        $deviceHash = $this->hashDeviceKey($data['device_id']);
        $pushTokenHash = empty($data['push_token']) ? null : $this->hashDeviceKey($data['push_token']);

        $device = ClientDevice::query()
            ->where('user_id', $user->id)
            ->where('device_key_hash', $deviceHash)
            ->first();

        if (!$device) {
            $device = new ClientDevice([
                'user_id' => $user->id,
                'device_key_hash' => $deviceHash,
            ]);
        }

        $device->fill([
            'sanctum_token_id' => $sanctumTokenId ?? $device->sanctum_token_id,
            'device_name' => $data['device_name'] ?? $device->device_name,
            'platform' => $data['platform'] ?? $device->platform ?? 'unknown',
            'os_version' => $data['os_version'] ?? $device->os_version,
            'app_version' => $data['app_version'] ?? $device->app_version,
            'push_token_hash' => $pushTokenHash ?? $device->push_token_hash,
            'last_seen_at' => time(),
            'revoked_at' => null,
        ]);
        $device->save();

        return $device;
    }

    public function listForUser(User $user)
    {
        return ClientDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->get();
    }

    public function activeCount(User $user): int
    {
        return ClientDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->count();
    }

    public function canRegister(User $user, string $deviceId): bool
    {
        if (!$user->device_limit) {
            return true;
        }

        $hash = $this->hashDeviceKey($deviceId);
        $exists = ClientDevice::query()
            ->where('user_id', $user->id)
            ->where('device_key_hash', $hash)
            ->whereNull('revoked_at')
            ->exists();

        return $exists || $this->activeCount($user) < $user->device_limit;
    }

    public function revoke(User $user, int $deviceId): ?ClientDevice
    {
        $device = ClientDevice::query()
            ->where('user_id', $user->id)
            ->where('id', $deviceId)
            ->whereNull('revoked_at')
            ->first();

        if (!$device) {
            return null;
        }

        $device->revoked_at = time();
        $device->save();

        if ($device->sanctum_token_id) {
            $user->tokens()->where('id', $device->sanctum_token_id)->delete();
        }

        return $device;
    }

    public function revokeCurrent(User $user, ?int $sanctumTokenId, ?string $deviceId = null): void
    {
        $device = null;
        $query = ClientDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at');

        if ($sanctumTokenId) {
            $device = (clone $query)->where('sanctum_token_id', $sanctumTokenId)->first();
        }

        if (!$device && $deviceId) {
            $device = (clone $query)->where('device_key_hash', $this->hashDeviceKey($deviceId))->first();
        }

        if ($device) {
            $device->revoked_at = time();
            $device->save();
        }

        if ($sanctumTokenId) {
            $user->tokens()->where('id', $sanctumTokenId)->delete();
        }
    }

    public function hashDeviceKey(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
