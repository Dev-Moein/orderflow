<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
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

    private function createOrderAt(
        Shop $shop,
        Customer $customer,
        string $orderNumber,
        OrderStatus $status,
        int $subtotal,
        int $discount,
        string $createdAtUtc,
    ): Order {
        $order = new Order();
        $order->shop_id = $shop->id;
        $order->customer_id = $customer->id;
        $order->order_number = $orderNumber;
        $order->status = $status;
        $order->subtotal = $subtotal;
        $order->discount = $discount;
        $order->total = $subtotal - $discount;
        $order->created_at = CarbonImmutable::parse($createdAtUtc, 'UTC');
        $order->updated_at = CarbonImmutable::parse($createdAtUtc, 'UTC');
        $order->save();

        return $order;
    }

    public function test_unauthenticated_and_shopless_users_are_rejected(): void
    {
        $this->getJson('/api/dashboard')->assertStatus(401);

        $userWithoutShop = User::factory()->create();
        $token = $userWithoutShop->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(403);
    }

    public function test_empty_shop_returns_zeroed_summary_all_six_statuses_14_jalali_days_and_empty_top_products(): void
    {
        // 2026-11-26 06:30:00 UTC = 1405-09-05 10:00:00 Asia/Tehran
        $this->travelTo(CarbonImmutable::parse('2026-11-26 06:30:00', 'UTC'));

        [, , $token] = $this->createUserWithShop();

        $response = $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertExactJson([
                'summary' => [
                    'today_sales' => 0,
                    'today_orders_count' => 0,
                    'current_month_sales' => 0,
                    'current_month_orders_count' => 0,
                    'previous_month_sales' => 0,
                    'pending_orders_count' => 0,
                    'delivered_orders_count' => 0,
                    'cancelled_orders_count' => 0,
                ],
                'order_status_breakdown' => [
                    'pending' => 0,
                    'confirmed' => 0,
                    'processing' => 0,
                    'shipped' => 0,
                    'delivered' => 0,
                    'cancelled' => 0,
                ],
                'sales_chart' => [
                    ['date' => '1405-08-22', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-23', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-24', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-25', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-26', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-27', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-28', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-29', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-08-30', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-09-01', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-09-02', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-09-03', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-09-04', 'orders_count' => 0, 'sales' => 0],
                    ['date' => '1405-09-05', 'orders_count' => 0, 'sales' => 0],
                ],
                'top_products' => [],
            ]);

        $this->assertCount(14, $response->json('sales_chart'));
    }

    public function test_sales_calculations_jalali_tehran_boundaries_discounts_and_cancelled_exclusion(): void
    {
        // Frozen at 2026-11-26 06:30:00 UTC = 1405-09-05 10:00:00 Asia/Tehran
        $this->travelTo(CarbonImmutable::parse('2026-11-26 06:30:00', 'UTC'));

        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        // Today in Tehran (1405-09-05):
        // 2026-11-25 21:00:00 UTC = 1405-09-05 00:30:00 Asia/Tehran (counts as today even though Nov 25 UTC)
        $this->createOrderAt($shop, $customer, 'ORD-000001', OrderStatus::Pending, 150000, 50000, '2026-11-25 21:00:00'); // net 100,000
        $this->createOrderAt($shop, $customer, 'ORD-000002', OrderStatus::Confirmed, 200000, 0, '2026-11-26 01:00:00'); // net 200,000
        $this->createOrderAt($shop, $customer, 'ORD-000003', OrderStatus::Processing, 300000, 0, '2026-11-26 03:00:00'); // net 300,000
        $this->createOrderAt($shop, $customer, 'ORD-000004', OrderStatus::Shipped, 400000, 0, '2026-11-26 04:00:00'); // net 400,000
        $this->createOrderAt($shop, $customer, 'ORD-000005', OrderStatus::Delivered, 500000, 100000, '2026-11-26 05:00:00'); // net 400,000
        // Cancelled today -> excluded from sales & chart, included in breakdown/cancelled count
        $this->createOrderAt($shop, $customer, 'ORD-000006', OrderStatus::Cancelled, 999000, 0, '2026-11-26 05:30:00');

        // Yesterday in Tehran (1405-09-04 23:59:59 Asia/Tehran = 2026-11-25 20:29:59 UTC)
        $this->createOrderAt($shop, $customer, 'ORD-000007', OrderStatus::Delivered, 250000, 0, '2026-11-25 20:29:59');

        // First second of current Jalali month Azar (1405-09-01 00:00:00 Asia/Tehran = 2026-11-21 20:30:00 UTC)
        $this->createOrderAt($shop, $customer, 'ORD-000008', OrderStatus::Delivered, 350000, 0, '2026-11-21 20:30:00');

        // Last second of previous Jalali month Aban (1405-08-30 23:59:59 Asia/Tehran = 2026-11-21 20:29:59 UTC)
        $this->createOrderAt($shop, $customer, 'ORD-000009', OrderStatus::Delivered, 600000, 100000, '2026-11-21 20:29:59'); // net 500,000

        // First second of Aban (1405-08-01 00:00:00 Asia/Tehran = 2026-10-22 20:30:00 UTC)
        $this->createOrderAt($shop, $customer, 'ORD-000010', OrderStatus::Confirmed, 300000, 0, '2026-10-22 20:30:00');

        // Last second of Mehr (1405-07-30 23:59:59 Asia/Tehran = 2026-10-22 20:29:59 UTC) -> excluded from previous month
        $this->createOrderAt($shop, $customer, 'ORD-000011', OrderStatus::Delivered, 900000, 0, '2026-10-22 20:29:59');

        $response = $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(200);

        // Today sales = 100k + 200k + 300k + 400k + 400k = 1,400,000 (5 orders)
        // Current month (Azar) = 1,400,000 + 250,000 + 350,000 = 2,000,000 (7 orders)
        // Previous month (Aban) = 500,000 + 300,000 = 800,000
        $response->assertJsonPath('summary.today_sales', 1400000)
            ->assertJsonPath('summary.today_orders_count', 5)
            ->assertJsonPath('summary.current_month_sales', 2000000)
            ->assertJsonPath('summary.current_month_orders_count', 7)
            ->assertJsonPath('summary.previous_month_sales', 800000)
            ->assertJsonPath('summary.pending_orders_count', 1)
            ->assertJsonPath('summary.delivered_orders_count', 5)
            ->assertJsonPath('summary.cancelled_orders_count', 1)
            ->assertJsonPath('order_status_breakdown', [
                'pending' => 1,
                'confirmed' => 2,
                'processing' => 1,
                'shipped' => 1,
                'delivered' => 5,
                'cancelled' => 1,
            ]);

        $chart = collect($response->json('sales_chart'))->keyBy('date');
        $this->assertSame(['date' => '1405-09-05', 'orders_count' => 5, 'sales' => 1400000], $chart->get('1405-09-05'));
        $this->assertSame(['date' => '1405-09-04', 'orders_count' => 1, 'sales' => 250000], $chart->get('1405-09-04'));
        $this->assertSame(['date' => '1405-09-01', 'orders_count' => 1, 'sales' => 350000], $chart->get('1405-09-01'));
        $this->assertSame(['date' => '1405-08-30', 'orders_count' => 1, 'sales' => 500000], $chart->get('1405-08-30'));
        $this->assertSame(['date' => '1405-08-29', 'orders_count' => 0, 'sales' => 0], $chart->get('1405-08-29'));
    }

    public function test_top_products_ranking_tie_breaking_null_product_id_snapshots_and_large_integers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-26 06:30:00', 'UTC'));

        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $products = Product::factory()->count(6)->create(['shop_id' => $shop->id]);

        $order1 = $this->createOrderAt($shop, $customer, 'ORD-000001', OrderStatus::Delivered, 20000000000000, 0, '2026-11-26 02:00:00');
        $order2 = $this->createOrderAt($shop, $customer, 'ORD-000002', OrderStatus::Confirmed, 500000, 0, '2026-11-26 03:00:00');
        $cancelledOrder = $this->createOrderAt($shop, $customer, 'ORD-000003', OrderStatus::Cancelled, 9000000, 0, '2026-11-26 04:00:00');

        // Product 0: qty 10, large integer line_total 20,000,000,000,000 (rank 1)
        $order1->items()->create([
            'product_id' => $products[0]->id,
            'product_name' => 'محصول الف',
            'product_sku' => 'SKU-A',
            'unit_price' => 2000000000000,
            'quantity' => 10,
            'line_total' => 20000000000000,
        ]);

        // Product 1 & Product 2 tie at qty 5; Product 2 has higher sales (rank 2 vs rank 3)
        $order2->items()->create([
            'product_id' => $products[1]->id,
            'product_name' => 'محصول ب',
            'product_sku' => 'SKU-B',
            'unit_price' => 10000,
            'quantity' => 5,
            'line_total' => 50000,
        ]);
        $order2->items()->create([
            'product_id' => $products[2]->id,
            'product_name' => 'محصول ج',
            'product_sku' => 'SKU-C',
            'unit_price' => 40000,
            'quantity' => 5,
            'line_total' => 200000,
        ]);

        // Two unrelated deleted products (product_id = NULL) sharing the same name must not merge
        $order2->items()->create([
            'product_id' => null,
            'product_name' => 'محصول حذف‌شده',
            'product_sku' => 'OLD-1',
            'unit_price' => 30000,
            'quantity' => 4,
            'line_total' => 120000,
        ]);
        $order2->items()->create([
            'product_id' => null,
            'product_name' => 'محصول حذف‌شده',
            'product_sku' => 'OLD-2',
            'unit_price' => 30000,
            'quantity' => 3,
            'line_total' => 90000,
        ]);

        // 6th product with qty 1 -> excluded by top 5 limit
        $order2->items()->create([
            'product_id' => $products[3]->id,
            'product_name' => 'محصول ششم',
            'product_sku' => 'SKU-6',
            'unit_price' => 10000,
            'quantity' => 1,
            'line_total' => 10000,
        ]);

        // Cancelled order item -> excluded from top products
        $cancelledOrder->items()->create([
            'product_id' => $products[4]->id,
            'product_name' => 'محصول لغوشده',
            'product_sku' => 'SKU-X',
            'unit_price' => 90000,
            'quantity' => 100,
            'line_total' => 9000000,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(200);

        $this->assertIsInt($response->json('summary.today_sales'));
        $this->assertSame(20000000500000, $response->json('summary.today_sales'));

        $topProducts = $response->json('top_products');
        $this->assertCount(5, $topProducts);

        $this->assertSame($products[0]->id, $topProducts[0]['product_id']);
        $this->assertSame(10, $topProducts[0]['total_quantity']);
        $this->assertIsInt($topProducts[0]['total_sales']);
        $this->assertSame(20000000000000, $topProducts[0]['total_sales']);

        $this->assertSame($products[2]->id, $topProducts[1]['product_id']);
        $this->assertSame($products[1]->id, $topProducts[2]['product_id']);

        $this->assertNull($topProducts[3]['product_id']);
        $this->assertSame('محصول حذف‌شده', $topProducts[3]['product_name']);
        $this->assertSame(4, $topProducts[3]['total_quantity']);

        $this->assertNull($topProducts[4]['product_id']);
        $this->assertSame(3, $topProducts[4]['total_quantity']);
    }

    public function test_tenant_isolation_and_query_efficiency(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-26 06:30:00', 'UTC'));

        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $customerA = Customer::factory()->create(['shop_id' => $shopA->id]);
        $productA = Product::factory()->create(['shop_id' => $shopA->id]);

        $customerB = Customer::factory()->create(['shop_id' => $shopB->id]);
        $productB = Product::factory()->create(['shop_id' => $shopB->id]);

        $orderA = $this->createOrderAt($shopA, $customerA, 'ORD-000001', OrderStatus::Delivered, 100000, 0, '2026-11-26 05:00:00');
        $orderA->items()->create([
            'product_id' => $productA->id,
            'product_name' => 'محصول الف',
            'product_sku' => null,
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        // Shop B has large orders and items that must never leak into Shop A
        $orderB = $this->createOrderAt($shopB, $customerB, 'ORD-000001', OrderStatus::Delivered, 9999000, 0, '2026-11-26 05:00:00');
        $orderB->items()->create([
            'product_id' => $productB->id,
            'product_name' => 'محصول ب',
            'product_sku' => null,
            'unit_price' => 9999000,
            'quantity' => 50,
            'line_total' => 9999000,
        ]);

        DB::enableQueryLog();
        $response = $this->withToken($tokenA)
            ->getJson("/api/dashboard?shop_id={$shopB->id}")
            ->assertStatus(200);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertJsonPath('summary.today_sales', 100000)
            ->assertJsonPath('summary.today_orders_count', 1)
            ->assertJsonPath('summary.delivered_orders_count', 1)
            ->assertJsonPath('order_status_breakdown.delivered', 1)
            ->assertJsonCount(1, 'top_products')
            ->assertJsonPath('top_products.0.product_id', $productA->id);

        // Auth + Shop + 4 dashboard aggregate queries <= 8 total queries
        $this->assertLessThanOrEqual(8, count($queries));
    }

    public function test_zero_total_orders_and_orders_older_than_14_days(): void
    {
        // Frozen at 2026-11-26 06:30:00 UTC = 1405-09-05 10:00:00 Asia/Tehran
        $this->travelTo(CarbonImmutable::parse('2026-11-26 06:30:00', 'UTC'));

        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        // 100% discount (zero total) order today -> counted in order counts, adds 0 to sales
        $this->createOrderAt($shop, $customer, 'ORD-000001', OrderStatus::Confirmed, 100000, 100000, '2026-11-26 04:00:00');

        // Order older than 14 days (2026-11-01 = 1405-08-10, 25 days earlier) -> excluded from 14-day chart, included in breakdown
        $this->createOrderAt($shop, $customer, 'ORD-000002', OrderStatus::Pending, 250000, 0, '2026-11-01 10:00:00');

        $response = $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertStatus(200);

        $response->assertJsonPath('summary.today_sales', 0)
            ->assertJsonPath('summary.today_orders_count', 1)
            ->assertJsonPath('summary.current_month_sales', 0)
            ->assertJsonPath('summary.current_month_orders_count', 1)
            ->assertJsonPath('summary.pending_orders_count', 1)
            ->assertJsonPath('order_status_breakdown.confirmed', 1)
            ->assertJsonPath('order_status_breakdown.pending', 1);

        $chart = collect($response->json('sales_chart'));
        $this->assertCount(14, $chart);
        $this->assertSame(1, $chart->sum('orders_count'));
        $this->assertSame(0, $chart->sum('sales'));
        $this->assertSame(['date' => '1405-09-05', 'orders_count' => 1, 'sales' => 0], $chart->last());
    }
}
