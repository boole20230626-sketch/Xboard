<?php

namespace App\Http\Resources\Client;

use App\Models\Plan;
use App\Services\PlanService;
use App\Utils\Helper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Plan $plan */
        $plan = $this->resource;

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'traffic_text' => Helper::trafficConvert($plan->transfer_enable * 1073741824),
            'periods' => $this->periods($plan),
            'device_limit' => $plan->device_limit,
            'speed_limit' => $plan->speed_limit,
            'tags' => $plan->tags ?? [],
            'content' => $plan->content,
        ];
    }

    private function periods(Plan $plan): array
    {
        $periods = [];
        foreach ((array) $plan->prices as $period => $price) {
            if ($price === null || $price <= 0) {
                continue;
            }
            $periods[] = [
                'period' => PlanService::getLegacyPeriod((string) $period),
                'period_key' => $period,
                'period_text' => $this->periodText((string) $period),
                'price' => (float) $price,
                'currency' => 'CNY',
            ];
        }

        return $periods;
    }

    private function periodText(string $period): string
    {
        return match ($period) {
            Plan::PERIOD_MONTHLY => '1个月',
            Plan::PERIOD_QUARTERLY => '3个月',
            Plan::PERIOD_HALF_YEARLY => '6个月',
            Plan::PERIOD_YEARLY => '12个月',
            Plan::PERIOD_TWO_YEARLY => '24个月',
            Plan::PERIOD_THREE_YEARLY => '36个月',
            Plan::PERIOD_ONETIME => '一次性',
            Plan::PERIOD_RESET_TRAFFIC => '重置流量',
            default => $period,
        };
    }
}
