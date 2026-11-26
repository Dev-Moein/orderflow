<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithShop(string $shopName = 'فروشگاه تست'): array
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => $shopName]);
        $shop->orderNumberSequence()->create(['last_number' => 0]);
        $token = $user->createToken('web')->plainTextToken;

        return [$user, $shop, $token];
    }

    private function createPendingOrder(string $token, int $shopId): int
    {
        $customer = Customer::factory()->create(['shop_id' => $shopId]);
        $product = Product::factory()->create(['shop_id' => $shopId, 'price' => 100000, 'is_active' => true]);

        return $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->json('order.id');
    }

    public function test_full_happy_path_transitions_and_chronological_history(): void
    {
        [$user, $shop, $token] = $this->createUserWithShop();
        $orderId = $this->createPendingOrder($token, $shop->id);

        // pending -> confirmed
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'note' => '  تأیید تلفنی مشتری  ',
            ])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'confirmed');

        // confirmed -> processing
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", [
                'status' => 'processing',
                'note' => 'در حال بسته‌بندی',
            ])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'processing');

        // processing -> shipped
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", [
                'status' => 'shipped',
            ])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'shipped');

        // shipped -> delivered
        $res = $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", [
                'status' => 'delivered',
                'note' => 'تحویل داده شد',
            ])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'delivered')
            ->assertJsonCount(5, 'order.status_histories');

        // Verify chronological history via show endpoint too
        $showRes = $this->withToken($token)
            ->getJson("/api/orders/{$orderId}")
            ->assertStatus(200)
            ->assertJsonCount(5, 'order.status_histories');

        $histories = $showRes->json('order.status_histories');

        $this->assertNull($histories[0]['old_status']);
        $this->assertSame('pending', $histories[0]['new_status']);
        $this->assertSame($user->id, $histories[0]['changed_by']['id']);

        $this->assertSame('pending', $histories[1]['old_status']);
        $this->assertSame('confirmed', $histories[1]['new_status']);
        $this->assertSame('تأیید تلفنی مشتری', $histories[1]['note']);

        $this->assertSame('confirmed', $histories[2]['old_status']);
        $this->assertSame('processing', $histories[2]['new_status']);

        $this->assertSame('processing', $histories[3]['old_status']);
        $this->assertSame('shipped', $histories[3]['new_status']);
        $this->assertNull($histories[3]['note']);

        $this->assertSame('shipped', $histories[4]['old_status']);
        $this->assertSame('delivered', $histories[4]['new_status']);
        $this->assertSame('تحویل داده شد', $histories[4]['note']);
        $this->assertSame($res->json('order.status_histories'), $histories);
    }

    public function test_cancellation_allowed_from_pending_confirmed_and_processing(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        // pending -> cancelled
        $order1 = $this->createPendingOrder($token, $shop->id);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order1}/status", ['status' => 'cancelled', 'note' => 'انصراف مشتری'])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'cancelled');

        // confirmed -> cancelled
        $order2 = $this->createPendingOrder($token, $shop->id);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order2}/status", ['status' => 'confirmed'])
            ->assertStatus(200);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order2}/status", ['status' => 'cancelled'])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'cancelled');

        // processing -> cancelled
        $order3 = $this->createPendingOrder($token, $shop->id);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order3}/status", ['status' => 'confirmed'])
            ->assertStatus(200);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order3}/status", ['status' => 'processing'])
            ->assertStatus(200);
        $this->withToken($token)
            ->patchJson("/api/orders/{$order3}/status", ['status' => 'cancelled'])
            ->assertStatus(200)
            ->assertJsonPath('order.status', 'cancelled');
    }

    public function test_invalid_skip_backward_same_and_terminal_transitions_are_rejected_without_history(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $orderId = $this->createPendingOrder($token, $shop->id);

        // Same status: pending -> pending
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'pending'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Skip: pending -> processing
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'processing'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Move to confirmed
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'confirmed'])
            ->assertStatus(200);

        // Backward: confirmed -> pending
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'pending'])
            ->assertStatus(422);

        // Skip: confirmed -> shipped
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'shipped'])
            ->assertStatus(422);

        // Move to processing -> shipped
        $this->withToken($token)->patchJson("/api/orders/{$orderId}/status", ['status' => 'processing'])->assertStatus(200);

        // Skip: processing -> delivered
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'delivered'])
            ->assertStatus(422);

        // Backward: processing -> confirmed
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'confirmed'])
            ->assertStatus(422);

        $this->withToken($token)->patchJson("/api/orders/{$orderId}/status", ['status' => 'shipped'])->assertStatus(200);

        // shipped -> cancelled is forbidden
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'cancelled'])
            ->assertStatus(422);

        // shipped -> delivered (terminal)
        $this->withToken($token)->patchJson("/api/orders/{$orderId}/status", ['status' => 'delivered'])->assertStatus(200);

        // delivered -> any status rejected
        foreach (OrderStatus::cases() as $status) {
            $this->withToken($token)
                ->patchJson("/api/orders/{$orderId}/status", ['status' => $status->value])
                ->assertStatus(422);
        }

        // Cancelled order -> any status rejected
        $cancelledOrderId = $this->createPendingOrder($token, $shop->id);
        $this->withToken($token)->patchJson("/api/orders/{$cancelledOrderId}/status", ['status' => 'cancelled'])->assertStatus(200);

        foreach (OrderStatus::cases() as $status) {
            $this->withToken($token)
                ->patchJson("/api/orders/{$cancelledOrderId}/status", ['status' => $status->value])
                ->assertStatus(422);
        }

        // Verify no rejected transition created duplicate history
        $this->assertSame(5, OrderStatusHistory::where('order_id', $orderId)->count());
        $this->assertSame(2, OrderStatusHistory::where('order_id', $cancelledOrderId)->count());
    }

    public function test_validation_rejects_invalid_status_and_malformed_or_long_notes(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $orderId = $this->createPendingOrder($token, $shop->id);

        // Missing status
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Invalid status
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'unknown'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        // Malformed note (array)
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'confirmed', 'note' => ['bad']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['note']);

        // Note exceeding max 2000 chars
        $this->withToken($token)
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'confirmed', 'note' => str_repeat('a', 2001)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['note']);
    }

    public function test_authorization_and_tenant_isolation_for_status_updates(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب');

        $orderBId = $this->createPendingOrder($tokenB, $shopB->id);

        // Unauthenticated
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])
            ->patchJson("/api/orders/{$orderBId}/status", ['status' => 'confirmed'])
            ->assertStatus(401);

        // Cross-tenant order returns 404 (no existence leak)
        $this->withToken($tokenA)
            ->patchJson("/api/orders/{$orderBId}/status", ['status' => 'confirmed'])
            ->assertStatus(404);

        // Missing order returns 404
        $this->withToken($tokenA)
            ->patchJson('/api/orders/999999/status', ['status' => 'confirmed'])
            ->assertStatus(404);

        // User without shop returns 403
        $userWithoutShop = User::factory()->create();
        $noShopToken = $userWithoutShop->createToken('web')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($noShopToken)
            ->patchJson("/api/orders/{$orderBId}/status", ['status' => 'confirmed'])
            ->assertStatus(403);

        // Shop B's order remains pending
        $this->assertDatabaseHas('orders', [
            'id' => $orderBId,
            'shop_id' => $shopB->id,
            'status' => 'pending',
        ]);
    }

    public function test_status_update_rolls_back_when_history_creation_fails(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $orderId = $this->createPendingOrder($token, $shop->id);

        OrderStatusHistory::creating(function (): void {
            throw new RuntimeException('Simulated history insert failure');
        });

        try {
            $this->withToken($token)
                ->patchJson("/api/orders/{$orderId}/status", [
                    'status' => 'confirmed',
                    'note' => 'باید رول‌بک شود',
                ])
                ->assertStatus(500);
        } finally {
            OrderStatusHistory::flushEventListeners();
        }

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'pending',
        ]);
        $this->assertSame(1, OrderStatusHistory::where('order_id', $orderId)->count());
    }
}
