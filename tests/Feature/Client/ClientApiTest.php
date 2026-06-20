<?php

namespace Tests\Feature\Client;

use App\Models\ClientAccount;
use App\Models\ClientDevice;
use App\Models\ClientOrderIdempotency;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Utils\Helper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ClientApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forever('admin_settings', [
            'app_name' => 'XBoard',
            'default_remind_expire' => 1,
            'default_remind_traffic' => 1,
            'try_out_plan_id' => 0,
            'password_limit_enable' => 0,
        ]);
    }

    public function test_bootstrap_without_token_creates_anonymous_user_account_and_hashed_device(): void
    {
        $response = $this->postJson('/api/v1/client/bootstrap', $this->devicePayload());

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonStructure([
                'data' => [
                    'auth_token',
                    'account' => ['id', 'account_type', 'protection_status', 'email_masked', 'has_password'],
                    'device' => ['id', 'device_name', 'platform', 'is_current'],
                    'home_state',
                    'config',
                ],
            ]);

        $this->assertDatabaseCount('v2_user', 1);
        $this->assertDatabaseCount('v2_client_accounts', 1);
        $this->assertDatabaseCount('v2_client_devices', 1);
        $this->assertDatabaseMissing('v2_client_devices', ['device_key_hash' => 'device-stable-id']);
        $this->assertSame('anonymous', ClientAccount::query()->first()->account_type);
    }

    public function test_bootstrap_with_invalid_token_returns_token_invalid_and_does_not_create_user(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer invalid-token')
            ->postJson('/api/v1/client/bootstrap', $this->devicePayload());

        $response->assertStatus(401)
            ->assertJsonPath('code', 'TOKEN_INVALID');

        $this->assertDatabaseCount('v2_user', 0);
    }

    public function test_me_and_subscription_do_not_expose_subscription_or_node_secrets(): void
    {
        $plan = $this->createPlan();
        $user = $this->createUser('safe@example.com', [
            'plan_id' => $plan->id,
            'group_id' => $plan->group_id,
            'transfer_enable' => 10 * 1073741824,
            'd' => 1073741824,
            'expired_at' => time() + 86400,
            'device_limit' => 2,
        ]);
        ClientAccount::query()->create([
            'user_id' => $user->id,
            'account_type' => 'protected',
            'anonymous_id' => (string) \Illuminate\Support\Str::uuid(),
            'email_bound_at' => time(),
            'password_set_at' => time(),
        ]);
        $authToken = $this->issueToken($user);

        foreach (['/api/v1/client/me', '/api/v1/client/subscription'] as $uri) {
            $payload = $this->withHeader('Authorization', $authToken)
                ->withHeaders($this->clientHeaders())
                ->getJson($uri)
                ->assertOk()
                ->json('data');

            $encoded = json_encode($payload);
            $this->assertStringNotContainsString('subscribe_url', $encoded);
            $this->assertForbiddenKeysMissing($payload, ['uuid', 'server_key', 'protocol_settings', 'port']);
        }
    }

    public function test_order_creation_is_idempotent_with_idempotency_key(): void
    {
        $plan = $this->createPlan();
        $user = $this->createUser('orders@example.com');
        $authToken = $this->issueToken($user);

        $body = [
            'plan_id' => $plan->id,
            'period' => 'month_price',
            'order_type' => 'new',
        ];

        $first = $this->withHeader('Authorization', $authToken)
            ->withHeader('Idempotency-Key', 'same-key')
            ->withHeaders($this->clientHeaders())
            ->postJson('/api/v1/client/orders', $body)
            ->assertOk()
            ->json('data.trade_no');

        $second = $this->withHeader('Authorization', $authToken)
            ->withHeader('Idempotency-Key', 'same-key')
            ->withHeaders($this->clientHeaders())
            ->postJson('/api/v1/client/orders', $body)
            ->assertOk()
            ->json('data.trade_no');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('v2_order', 1);
        $this->assertDatabaseCount('v2_client_order_idempotency', 1);
    }

    public function test_order_detail_status_and_cancel_are_scoped_to_current_user(): void
    {
        $plan = $this->createPlan();
        $user = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $ownOrder = $this->createOrder($user, $plan, Order::STATUS_PENDING);
        $otherOrder = $this->createOrder($other, $plan, Order::STATUS_PENDING);
        $authToken = $this->issueToken($user);

        $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->getJson("/api/v1/client/orders/{$ownOrder->trade_no}")
            ->assertOk()
            ->assertJsonPath('data.trade_no', $ownOrder->trade_no);

        $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->getJson("/api/v1/client/orders/{$otherOrder->trade_no}")
            ->assertStatus(404);

        $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->postJson("/api/v1/client/orders/{$ownOrder->trade_no}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_nodes_are_sanitized_and_mobile_tun_is_rejected(): void
    {
        $plan = $this->createPlan();
        $user = $this->createUser('nodes@example.com', [
            'plan_id' => $plan->id,
            'group_id' => 1,
            'transfer_enable' => 10 * 1073741824,
            'expired_at' => time() + 86400,
        ]);
        Server::query()->create([
            'name' => 'Hong Kong 01',
            'type' => Server::TYPE_VMESS,
            'host' => 'example.com',
            'port' => '443',
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => ['1'],
            'route_ids' => [],
            'tags' => ['香港', '推荐'],
            'show' => true,
            'enabled' => true,
            'protocol_settings' => ['tls' => 1],
            'created_at' => time(),
            'updated_at' => time(),
        ]);
        $authToken = $this->issueToken($user);

        $data = $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->getJson('/api/v1/client/nodes?mode=proxy')
            ->assertOk()
            ->json('data');

        $encoded = json_encode($data);
        $this->assertStringNotContainsString('protocol_settings', $encoded);
        $this->assertForbiddenKeysMissing($data, ['port', 'server_key', 'password']);

        $this->withHeader('Authorization', $authToken)
            ->withHeaders(array_merge($this->clientHeaders(), ['X-Client-Platform' => 'ios']))
            ->getJson('/api/v1/client/nodes?mode=tun')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_devices_only_returns_current_user_devices_without_hash_or_token(): void
    {
        $user = $this->createUser('devices@example.com');
        $other = $this->createUser('other-devices@example.com');
        $ownDevice = ClientDevice::query()->create([
            'user_id' => $user->id,
            'device_key_hash' => hash('sha256', 'own-device'),
            'device_name' => 'Windows PC',
            'platform' => 'windows',
            'last_seen_at' => time(),
        ]);
        ClientDevice::query()->create([
            'user_id' => $other->id,
            'device_key_hash' => hash('sha256', 'other-device'),
            'device_name' => 'iPhone',
            'platform' => 'ios',
            'last_seen_at' => time(),
        ]);
        $authToken = $this->issueToken($user);

        $data = $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->getJson('/api/v1/client/devices')
            ->assertOk()
            ->json('data.items');

        $this->assertCount(1, $data);
        $this->assertSame($ownDevice->id, $data[0]['id']);
        $this->assertArrayNotHasKey('device_key_hash', $data[0]);
        $this->assertArrayNotHasKey('sanctum_token_id', $data[0]);
    }

    public function test_bind_email_rejects_existing_email_without_merging_assets(): void
    {
        $user = $this->createUser('anon@example.com');
        $existing = $this->createUser('existing@example.com');
        ClientAccount::query()->create([
            'user_id' => $user->id,
            'account_type' => 'anonymous',
            'anonymous_id' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $authToken = $this->issueToken($user);

        $this->withHeader('Authorization', $authToken)
            ->withHeaders($this->clientHeaders())
            ->postJson('/api/v1/client/account/bind-email', [
                'email' => $existing->email,
                'email_code' => '123456',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'EMAIL_ALREADY_EXISTS');

        $this->assertDatabaseHas('v2_user', ['id' => $user->id, 'email' => 'anon@example.com']);
    }

    private function clientHeaders(): array
    {
        return [
            'X-Client-Platform' => 'windows',
            'X-Client-Version' => '1.0.0',
            'X-Device-Id' => 'device-stable-id',
            'X-Device-Name' => 'Windows PC',
        ];
    }

    private function devicePayload(): array
    {
        return [
            'device_id' => 'device-stable-id',
            'device_name' => 'Windows PC',
            'platform' => 'windows',
            'os_version' => 'Windows 11',
            'app_version' => '1.0.0',
            'supported_modes' => ['proxy', 'global', 'tun'],
        ];
    }

    private function issueToken(User $user): string
    {
        $token = $user->createToken('test-client', ['*'], now()->addYear());
        $parts = explode('|', $token->plainTextToken);

        return 'Bearer ' . ($parts[1] ?? $parts[0]);
    }

    private function createUser(string $email, array $attributes = []): User
    {
        return User::query()->create(array_merge([
            'email' => $email,
            'password' => password_hash('password123', PASSWORD_DEFAULT),
            'uuid' => Helper::guid(true),
            'token' => Helper::guid(),
            'created_at' => time(),
            'updated_at' => time(),
        ], $attributes));
    }

    private function createPlan(array $attributes = []): Plan
    {
        return Plan::query()->create(array_merge([
            'group_id' => 1,
            'transfer_enable' => 10,
            'name' => 'Client Plan',
            'speed_limit' => 100,
            'show' => true,
            'sort' => 1,
            'renew' => true,
            'sell' => true,
            'prices' => ['monthly' => 9.99],
            'tags' => ['popular'],
            'device_limit' => 2,
            'capacity_limit' => null,
            'created_at' => time(),
            'updated_at' => time(),
        ], $attributes));
    }

    private function assertForbiddenKeysMissing(array $payload, array $keys): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, $keys, "Forbidden key [{$key}] was exposed.");
            if (is_array($value)) {
                $this->assertForbiddenKeysMissing($value, $keys);
            }
        }
    }

    private function createOrder(User $user, Plan $plan, int $status): Order
    {
        return Order::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'period' => 'monthly',
            'trade_no' => Helper::generateOrderNo(),
            'total_amount' => 999,
            'type' => Order::TYPE_NEW_PURCHASE,
            'status' => $status,
            'created_at' => time(),
            'updated_at' => time(),
        ]);
    }
}
