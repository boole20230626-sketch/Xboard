<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Resources\Client\ClientPaymentResource;
use App\Models\Payment;

class PaymentController extends Controller
{
    use ClientApiResponse;

    public function index()
    {
        return $this->clientHandle(fn() => [
            'items' => ClientPaymentResource::collection(
                Payment::query()->where('enable', true)->orderBy('sort')->get()
            )->resolve(),
        ]);
    }
}
