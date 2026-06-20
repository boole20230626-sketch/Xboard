<?php

namespace App\Http\Resources\Client;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Payment $payment */
        $payment = $this->resource;

        return [
            'id' => $payment->id,
            'method' => $payment->payment,
            'name' => $payment->name,
            'icon' => $payment->icon,
            'enabled' => (bool) $payment->enable,
        ];
    }
}
