<?php

namespace App\Http\Resources\Client;

use App\Models\Plan;
use App\Models\User;
use App\Utils\Helper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientSubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource['user'];
        /** @var Plan|null $plan */
        $plan = $this->resource['plan'];
        $traffic = $this->resource['traffic'];

        return [
            'status' => $this->resource['status'],
            'plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'remaining_traffic_bytes' => $traffic['remaining'],
            'remaining_traffic_text' => Helper::trafficConvert($traffic['remaining']),
            'used_traffic_bytes' => $traffic['total_used'],
            'total_traffic_bytes' => $traffic['total_available'],
            'usage_percentage' => round((float) $traffic['usage_percentage'], 2),
            'expired_at' => $user->expired_at,
            'device_limit' => $user->device_limit,
            'device_used' => $this->resource['device_used'],
            'renewable' => $plan ? (bool) $plan->renew : false,
            'upgradeable' => $plan !== null,
            'warnings' => $this->resource['warnings'] ?? [],
        ];
    }
}
