<?php

namespace App\Http\Resources\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientNodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tags = $this['tags'] ?? [];

        return [
            'id' => $this['id'],
            'region' => $tags[0] ?? null,
            'name' => $this['name'],
            'display_name' => $this['name'],
            'latency_ms' => null,
            'load' => null,
            'status' => !empty($this['is_online']) ? 'available' : 'maintenance',
            'is_recommended' => in_array('推荐', $tags, true) || in_array('recommended', $tags, true),
            'tags' => $tags,
            'supported_modes' => $this->supportedModes($request),
            'last_check_at' => $this['last_check_at'] ?? null,
        ];
    }

    private function supportedModes(Request $request): array
    {
        $platform = $request->header('X-Client-Platform');
        $modes = ['proxy', 'global'];
        if (in_array($platform, ['windows', 'macos'], true)) {
            $modes[] = 'tun';
        }

        return $modes;
    }
}
