<?php

namespace App\Http\Resources\Client;

use App\Models\Order;
use App\Services\PlanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return [
            'trade_no' => $order->trade_no,
            'status' => self::statusText((int) $order->status),
            'amount' => $order->total_amount,
            'handling_amount' => $order->handling_amount,
            'pay_amount' => $order->total_amount + ($order->handling_amount ?? 0),
            'period' => PlanService::getLegacyPeriod((string) $order->period),
            'plan' => $order->relationLoaded('plan') && $order->plan ? [
                'id' => $order->plan->id,
                'name' => $order->plan->name,
            ] : null,
            'created_at' => $order->created_at,
            'paid_at' => $order->paid_at,
        ];
    }

    public static function statusText(int $status): string
    {
        return match ($status) {
            Order::STATUS_PENDING => 'pending',
            Order::STATUS_PROCESSING => 'processing',
            Order::STATUS_COMPLETED => 'completed',
            Order::STATUS_CANCELLED, Order::STATUS_DISCOUNTED => 'cancelled',
            default => 'failed',
        };
    }
}
