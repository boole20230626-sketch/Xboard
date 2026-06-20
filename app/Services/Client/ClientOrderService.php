<?php

namespace App\Services\Client;

use App\Exceptions\ClientApiException;
use App\Http\Resources\Client\ClientOrderResource;
use App\Models\ClientOrderIdempotency;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\UserService;
use Illuminate\Support\Facades\DB;

class ClientOrderService
{
    public function __construct(private readonly ClientProfileService $profileService)
    {
    }

    public function create(User $user, array $data, ?string $idempotencyKey = null): array
    {
        $requestHash = $this->requestHash($data);

        if ($idempotencyKey) {
            $existing = ClientOrderIdempotency::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key_hash', $this->hashKey($idempotencyKey))
                ->first();

            if ($existing) {
                if (!hash_equals($existing->request_hash, $requestHash)) {
                    throw new ClientApiException('IDEMPOTENCY_KEY_CONFLICT', '重复请求参数不一致', 409);
                }

                $order = Order::query()
                    ->with('plan')
                    ->where('user_id', $user->id)
                    ->where('trade_no', $existing->trade_no)
                    ->first();

                if ($order) {
                    return ClientOrderResource::make($order)->resolve();
                }
            }
        }

        return DB::transaction(function () use ($user, $data, $idempotencyKey, $requestHash) {
            if (app(UserService::class)->isNotCompleteOrderByUserId($user->id)) {
                throw new ClientApiException('PAYMENT_PENDING', '你有一个未完成订单，请先支付或取消', 409);
            }

            $plan = Plan::query()->find($data['plan_id']);
            if (!$plan) {
                throw new ClientApiException('PLAN_NOT_FOUND', '套餐不存在', 404);
            }

            $order = OrderService::createFromRequest(
                $user,
                $plan,
                $data['period'],
                $data['coupon_code'] ?? null
            );
            $order->load('plan');

            if ($idempotencyKey) {
                ClientOrderIdempotency::query()->create([
                    'user_id' => $user->id,
                    'idempotency_key_hash' => $this->hashKey($idempotencyKey),
                    'trade_no' => $order->trade_no,
                    'request_hash' => $requestHash,
                ]);
            }

            return ClientOrderResource::make($order)->resolve();
        });
    }

    public function detail(User $user, string $tradeNo): array
    {
        $order = $this->findUserOrder($user, $tradeNo);

        return ClientOrderResource::make($order)->resolve();
    }

    public function checkout(User $user, string $tradeNo, string $paymentMethod, ?string $stripeToken = null): array
    {
        $order = Order::query()
            ->where('user_id', $user->id)
            ->where('trade_no', $tradeNo)
            ->where('status', Order::STATUS_PENDING)
            ->first();

        if (!$order) {
            throw new ClientApiException('ORDER_NOT_FOUND', '订单不存在或已支付', 404);
        }

        if ($order->total_amount <= 0) {
            if (!(new OrderService($order))->paid($order->trade_no)) {
                throw new ClientApiException('PAYMENT_FAILED', '支付失败', 400);
            }

            $order->refresh()->load('plan');
            return [
                'trade_no' => $order->trade_no,
                'payment_method' => 'free',
                'payment_action' => 'none',
                'payment_payload' => ['paid' => true],
                'order' => ClientOrderResource::make($order)->resolve(),
            ];
        }

        $payment = Payment::query()
            ->where('payment', $paymentMethod)
            ->where('enable', true)
            ->orderBy('sort')
            ->first();

        if (!$payment) {
            throw new ClientApiException('PAYMENT_METHOD_NOT_FOUND', '支付方式不可用', 404);
        }

        $order->handling_amount = null;
        if ($payment->handling_fee_fixed || $payment->handling_fee_percent) {
            $order->handling_amount = (int) round(($order->total_amount * ($payment->handling_fee_percent / 100)) + $payment->handling_fee_fixed);
        }
        $order->payment_id = $payment->id;
        $order->save();

        $result = (new PaymentService($payment->payment, $payment->id))->pay([
            'trade_no' => $order->trade_no,
            'total_amount' => $order->total_amount + ($order->handling_amount ?? 0),
            'user_id' => $order->user_id,
            'stripe_token' => $stripeToken,
        ]);

        $order->refresh()->load('plan');

        return [
            'trade_no' => $order->trade_no,
            'payment_method' => $payment->payment,
            'payment_action' => $this->paymentAction((int) $result['type']),
            'payment_payload' => $this->paymentPayload((int) $result['type'], $result['data']),
            'order' => ClientOrderResource::make($order)->resolve(),
        ];
    }

    public function status(User $user, string $tradeNo): array
    {
        $order = $this->findUserOrder($user, $tradeNo);
        $data = ClientOrderResource::make($order)->resolve();
        $data['message'] = $this->statusMessage($data['status']);
        $data['should_prompt_bind_email'] = $data['status'] === 'completed' && str_ends_with($user->email, '@client.local');

        if ((int) $order->status === Order::STATUS_COMPLETED) {
            $data['subscription'] = $this->profileService->subscription($user->refresh());
        }

        return $data;
    }

    public function cancel(User $user, string $tradeNo): array
    {
        $order = $this->findUserOrder($user, $tradeNo);
        if ((int) $order->status !== Order::STATUS_PENDING) {
            throw new ClientApiException('ORDER_CANNOT_CANCEL', '只能取消待支付订单', 409);
        }

        if (!(new OrderService($order))->cancel()) {
            throw new ClientApiException('ORDER_CANCEL_FAILED', '取消订单失败', 400);
        }

        $order->refresh()->load('plan');

        return ClientOrderResource::make($order)->resolve();
    }

    private function findUserOrder(User $user, string $tradeNo): Order
    {
        $order = Order::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->where('trade_no', $tradeNo)
            ->first();

        if (!$order) {
            throw new ClientApiException('ORDER_NOT_FOUND', '订单不存在', 404);
        }

        return $order;
    }

    private function requestHash(array $data): string
    {
        ksort($data);
        return hash('sha256', json_encode($data));
    }

    private function hashKey(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function paymentAction(int $type): string
    {
        return match ($type) {
            0 => 'show_qrcode',
            1 => 'open_url',
            default => 'in_app_pay',
        };
    }

    private function paymentPayload(int $type, mixed $data): array
    {
        return match ($type) {
            0 => ['qrcode' => $data],
            1 => ['url' => $data],
            default => ['data' => $data],
        };
    }

    private function statusMessage(string $status): string
    {
        return match ($status) {
            'pending' => '等待支付',
            'processing' => '支付确认中',
            'completed' => '套餐已开通',
            'cancelled' => '订单已取消',
            default => '支付失败',
        };
    }
}
