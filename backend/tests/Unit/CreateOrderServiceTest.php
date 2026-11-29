<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreateOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_execute_creates_new_customer_snapshots_and_handles_full_discount(): void
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => 'فروشگاه واحد']);
        $shop->orderNumberSequence()->create(['last_number' => 0]);

        $product = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'کفش ورزشی',
            'sku' => 'SHOE-1',
            'price' => 150000,
            'is_active' => true,
        ]);

        /** @var CreateOrderService $service */
        $service = app(CreateOrderService::class);

        $order = $service->execute($shop, $user, [
            'new_customer' => [
                'name' => 'سارا رضایی',
                'phone' => '09123334444',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'discount' => 300000,
        ]);

        $this->assertSame('ORD-000001', $order->order_number);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(300000, $order->subtotal);
        $this->assertSame(300000, $order->discount);
        $this->assertSame(0, $order->total);
        $this->assertSame('سارا رضایی', $order->customer->name);
        $this->assertCount(1, $order->items);
        $this->assertSame(150000, $order->items[0]->unit_price);
        $this->assertSame(300000, $order->items[0]->line_total);
    }

    public function test_execute_rejects_discount_exceeding_subtotal_and_multiplication_overflow(): void
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => 'فروشگاه سرریز']);
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => 50000,
            'is_active' => true,
        ]);

        /** @var CreateOrderService $service */
        $service = app(CreateOrderService::class);

        try {
            $service->execute($shop, $user, [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'discount' => 50001,
            ]);
            $this->fail('Expected ValidationException for discount > subtotal.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('discount', $e->errors());
        }

        try {
            $service->execute($shop, $user, [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => PHP_INT_MAX]],
            ]);
            $this->fail('Expected ValidationException for multiplication overflow.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.quantity', $e->errors());
        }

        $this->assertSame(0, Order::where('shop_id', $shop->id)->count());
    }
}
