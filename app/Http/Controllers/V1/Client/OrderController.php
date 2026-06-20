<?php

namespace App\Http\Controllers\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V1\Client\Concerns\ClientApiResponse;
use App\Http\Requests\Client\ClientCheckoutOrderRequest;
use App\Http\Requests\Client\ClientStoreOrderRequest;
use App\Services\Client\ClientOrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use ClientApiResponse;

    public function store(ClientStoreOrderRequest $request, ClientOrderService $service)
    {
        return $this->clientHandle(fn() => $service->create(
            $request->user(),
            $request->validated(),
            $request->header('Idempotency-Key')
        ));
    }

    public function show(string $trade_no, Request $request, ClientOrderService $service)
    {
        return $this->clientHandle(fn() => $service->detail($request->user(), $trade_no));
    }

    public function checkout(string $trade_no, ClientCheckoutOrderRequest $request, ClientOrderService $service)
    {
        return $this->clientHandle(fn() => $service->checkout(
            $request->user(),
            $trade_no,
            $request->input('payment_method'),
            $request->input('stripe_token')
        ));
    }

    public function status(string $trade_no, Request $request, ClientOrderService $service)
    {
        return $this->clientHandle(fn() => $service->status($request->user(), $trade_no));
    }

    public function cancel(string $trade_no, Request $request, ClientOrderService $service)
    {
        return $this->clientHandle(fn() => $service->cancel($request->user(), $trade_no));
    }
}
