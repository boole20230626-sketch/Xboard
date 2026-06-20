<?php

namespace App\Http\Resources\Client;

use App\Models\ClientDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientDeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ClientDevice $device */
        $device = $this->resource;

        return [
            'id' => $device->id,
            'device_name' => $device->device_name,
            'platform' => $device->platform,
            'os_version' => $device->os_version,
            'app_version' => $device->app_version,
            'is_current' => (bool) $device->getAttribute('is_current'),
            'last_seen_at' => $device->last_seen_at,
            'status' => $device->revoked_at ? 'revoked' : 'online',
        ];
    }
}
