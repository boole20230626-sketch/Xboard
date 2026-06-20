<?php

namespace App\Services\Client;

use App\Exceptions\ClientApiException;
use App\Http\Resources\Client\ClientNodeResource;
use App\Models\User;
use App\Services\ServerService;
use App\Services\UserService;
use Illuminate\Http\Request;

class ClientNodeService
{
    public function list(User $user, Request $request): array
    {
        $platform = $request->header('X-Client-Platform');
        $mode = $request->input('mode', 'proxy');

        if ($mode === 'tun' && !in_array($platform, ['windows', 'macos'], true)) {
            throw new ClientApiException('VALIDATION_FAILED', '当前平台不支持 TUN 模式', 422);
        }

        if (!app(UserService::class)->isAvailable($user)) {
            return [
                'recommended' => null,
                'groups' => [],
                'etag' => sha1('empty'),
            ];
        }

        $servers = collect(ServerService::getAvailableServers($user));
        if ($region = $request->input('region')) {
            $servers = $servers->filter(fn($server) => in_array($region, $server['tags'] ?? [], true));
        }

        $nodes = ClientNodeResource::collection($servers->values())->resolve();
        $groups = collect($nodes)
            ->groupBy(fn($node) => $node['region'] ?? '默认')
            ->map(fn($items, $region) => [
                'region' => $region,
                'nodes' => array_values($items->all()),
            ])
            ->values()
            ->all();

        return [
            'recommended' => $nodes[0] ?? null,
            'groups' => $groups,
            'etag' => sha1(json_encode(array_column($nodes, 'id'))),
        ];
    }
}
