<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTrackingAndPublicTest extends TestCase
{
    use RefreshDatabase;

    private function createShopOrder(string $shopName = 'فروشگاه تست'): array
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => $shopName]);
        $shop->orderNumberSequence()->create(['last_number' => 0]);
        $token = $user->createToken('web')->plainTextToken;

        $customer = Customer::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'سارا کریمی',
            'phone' => '09120001122',
            'email' => 'secret-customer@example.com',
            'address' => 'تهران، خیابان پاستور',
        ]);

        $product = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'کیف چرمی',
            'sku' => 'BAG-10',
            'price' => 500000,
            'is_active' => true,
        ]);

        $this->app['auth']->forgetGuards();

        $createRes = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2],
                ],
                'discount' => 100000,
                'notes' => 'یادداشت داخلی محرمانه فروشگاه',
                'shipping_address' => 'تهران، خیابان ولیعصر',
                'tracking_code' => 'POST-987654',
            ]);

        $createRes->assertStatus(201);
        $order = Order::findOrFail($createRes->json('order.id'));

        return [$user, $shop, $token, $order];
    }

    public function test_created_order_has_unguessable_public_token_and_tracking_fields(): void
    {
        [, , , $order] = $this->createShopOrder();

        $this->assertNotEmpty($order->public_token);
        $this->assertGreaterThanOrEqual(32, strlen($order->public_token));
        $this->assertSame('POST-987654', $order->tracking_code);
        $this->assertSame('تهران، خیابان ولیعصر', $order->shipping_address);
    }

    public function test_unauthenticated_tracking_update_is_rejected(): void
    {
        $this->patchJson('/api/orders/1/tracking', ['tracking_code' => 'NEW-123'])
            ->assertStatus(401);
    }

    public function test_owner_can_update_tracking_code_and_cross_tenant_is_isolated(): void
    {
        [, , $tokenA, $orderA] = $this->createShopOrder('فروشگاه الف');
        [, , $tokenB] = $this->createShopOrder('فروشگاه ب');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)
            ->patchJson("/api/orders/{$orderA->id}/tracking", ['tracking_code' => 'HACK-123'])
            ->assertStatus(404);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)
            ->patchJson("/api/orders/{$orderA->id}/tracking", [
                'tracking_code' => '  TRK-5544332211  ',
            ])
            ->assertOk()
            ->assertJsonPath('order.tracking_code', 'TRK-5544332211');

        $this->withToken($tokenA)
            ->patchJson("/api/orders/{$orderA->id}/tracking", [
                'tracking_code' => '',
            ])
            ->assertOk()
            ->assertJsonPath('order.tracking_code', null);
    }

    public function test_public_order_endpoint_returns_safe_invoice_without_auth_or_sensitive_leaks(): void
    {
        [, $shop, , $order] = $this->createShopOrder('گالری نمونه');
        $order->status = OrderStatus::Shipped;
        $order->save();

        $response = $this->getJson("/api/public/orders/{$order->public_token}");

        $response->assertOk()
            ->assertJsonPath('order.shop_name', 'گالری نمونه')
            ->assertJsonPath('order.order_number', $order->order_number)
            ->assertJsonPath('order.status', 'shipped')
            ->assertJsonPath('order.tracking_code', 'POST-987654')
            ->assertJsonPath('order.subtotal', 1000000)
            ->assertJsonPath('order.discount', 100000)
            ->assertJsonPath('order.total', 900000)
            ->assertJsonCount(1, 'order.items')
            ->assertJsonPath('order.items.0.product_name', 'کیف چرمی')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.items.0.line_total', 1000000);

        $this->assertNotEmpty($response->json('order.jalali_date'));

        $payload = $response->json('order');
        $this->assertArrayNotHasKey('id', $payload);
        $this->assertArrayNotHasKey('shop_id', $payload);
        $this->assertArrayNotHasKey('customer', $payload);
        $this->assertArrayNotHasKey('customer_id', $payload);
        $this->assertArrayNotHasKey('notes', $payload);
        $this->assertArrayNotHasKey('shipping_address', $payload);
        $this->assertSame($shop->name, $payload['shop_name']);
    }

    public function test_public_order_endpoint_returns_404_for_unknown_token(): void
    {
        $this->getJson('/api/public/orders/NonExistentPublicToken123456')
            ->assertStatus(404);
    }
}
