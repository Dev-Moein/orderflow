<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderNumberSequence;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithShop(string $shopName = 'فروشگاه تست', bool $withSequence = true): array
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => $shopName]);

        if ($withSequence) {
            $shop->orderNumberSequence()->create(['last_number' => 0]);
        }

        $token = $user->createToken('web')->plainTextToken;

        return [$user, $shop, $token];
    }

    public function test_unauthenticated_requests_to_orders_are_rejected(): void
    {
        $this->getJson('/api/orders')->assertStatus(401);
        $this->postJson('/api/orders', [])->assertStatus(401);
        $this->getJson('/api/orders/1')->assertStatus(401);
    }

    public function test_user_can_create_order_with_existing_customer_multiple_items_override_and_discount(): void
    {
        [$user, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id, 'name' => 'مریم کاظمی']);

        $productA = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'شال نخی',
            'sku' => 'SHAWL-1',
            'price' => 250000,
            'is_active' => true,
        ]);

        $productB = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'روسری ابریشم',
            'sku' => 'SCARF-2',
            'price' => 400000,
            'is_active' => true,
        ]);

        $response = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'discount' => 50000,
                'notes' => '  ارسال با پست پیشتاز  ',
                'items' => [
                    [
                        'product_id' => $productA->id,
                        'quantity' => 2,
                    ],
                    [
                        'product_id' => $productB->id,
                        'quantity' => 1,
                        'unit_price' => 350000, // override
                    ],
                ],
            ]);

        // subtotal = (250000 * 2) + (350000 * 1) = 850000; discount = 50000; total = 800000
        $response->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000001')
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.subtotal', 850000)
            ->assertJsonPath('order.discount', 50000)
            ->assertJsonPath('order.total', 800000)
            ->assertJsonPath('order.notes', 'ارسال با پست پیشتاز')
            ->assertJsonPath('order.customer.id', $customer->id)
            ->assertJsonCount(2, 'order.items')
            ->assertJsonPath('order.items.0.product_name', 'شال نخی')
            ->assertJsonPath('order.items.0.product_sku', 'SHAWL-1')
            ->assertJsonPath('order.items.0.unit_price', 250000)
            ->assertJsonPath('order.items.0.line_total', 500000)
            ->assertJsonPath('order.items.1.unit_price', 350000)
            ->assertJsonPath('order.items.1.line_total', 350000)
            ->assertJsonCount(1, 'order.status_histories')
            ->assertJsonPath('order.status_histories.0.old_status', null)
            ->assertJsonPath('order.status_histories.0.new_status', 'pending')
            ->assertJsonPath('order.status_histories.0.changed_by.id', $user->id)
            ->assertJsonMissingPath('order.shop_id');

        $this->assertDatabaseHas('order_number_sequences', [
            'shop_id' => $shop->id,
            'last_number' => 1,
        ]);
    }

    public function test_user_can_create_order_with_inline_customer_and_rolls_back_on_failure(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $product = Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => 100000,
            'is_active' => true,
        ]);

        // Valid inline customer creation
        $response = $this->withToken($token)
            ->postJson('/api/orders', [
                'new_customer' => [
                    'name' => '  حسین رضایی  ',
                    'phone' => ' 09123456789 ',
                    'email' => ' Hossein@Example.com ',
                    'address' => 'شیراز',
                ],
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000001')
            ->assertJsonPath('order.customer.name', 'حسین رضایی')
            ->assertJsonPath('order.customer.email', 'hossein@example.com');

        $this->assertDatabaseHas('customers', [
            'shop_id' => $shop->id,
            'name' => 'حسین رضایی',
        ]);

        // Failed order creation (discount > subtotal) must roll back inline customer too
        $this->withToken($token)
            ->postJson('/api/orders', [
                'new_customer' => [
                    'name' => 'مشتری ناموفق',
                    'phone' => '09120009988',
                ],
                'discount' => 200000,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['discount']);

        $this->assertDatabaseMissing('customers', [
            'shop_id' => $shop->id,
            'name' => 'مشتری ناموفق',
        ]);

        // Simulated DB exception after inline customer creation must roll back customer, sequence, order
        Order::creating(function (): void {
            throw new RuntimeException('Simulated order insert failure');
        });

        try {
            $this->withToken($token)
                ->postJson('/api/orders', [
                    'new_customer' => [
                        'name' => 'مشتری رول‌بک',
                        'phone' => '09120007766',
                    ],
                    'items' => [
                        ['product_id' => $product->id, 'quantity' => 1],
                    ],
                ])
                ->assertStatus(500);
        } finally {
            Order::flushEventListeners();
        }

        $this->assertDatabaseMissing('customers', ['name' => 'مشتری رول‌بک']);
        $this->assertDatabaseHas('order_number_sequences', [
            'shop_id' => $shop->id,
            'last_number' => 1,
        ]);
    }

    public function test_order_validation_rules_and_bounds(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $activeCustomer = Customer::factory()->create(['shop_id' => $shop->id]);
        $archivedCustomer = Customer::factory()->create(['shop_id' => $shop->id]);
        $archivedCustomer->delete();

        $activeProduct = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => true]);
        $inactiveProduct = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => false]);
        $archivedProduct = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => true]);
        $archivedProduct->delete();

        // Missing customer and items
        $this->withToken($token)
            ->postJson('/api/orders', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id', 'new_customer', 'items']);

        // Both customer_id and new_customer supplied
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'new_customer' => ['name' => 'علی', 'phone' => '09120000000'],
                'items' => [['product_id' => $activeProduct->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id', 'new_customer']);

        // Archived customer rejected
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $archivedCustomer->id,
                'items' => [['product_id' => $activeProduct->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);

        // Inactive and archived products rejected
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [['product_id' => $inactiveProduct->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.product_id']);

        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [['product_id' => $archivedProduct->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.product_id']);

        // Duplicate product IDs rejected
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [
                    ['product_id' => $activeProduct->id, 'quantity' => 1],
                    ['product_id' => $activeProduct->id, 'quantity' => 2],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.product_id', 'items.1.product_id']);

        // Quantity, unit_price, and discount bounds
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'discount' => -10,
                'items' => [
                    ['product_id' => $activeProduct->id, 'quantity' => 0, 'unit_price' => -1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['discount', 'items.0.quantity', 'items.0.unit_price']);

        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [
                    ['product_id' => $activeProduct->id, 'quantity' => 10001, 'unit_price' => 10000000001],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity', 'items.0.unit_price']);

        // Float unit_price rejected
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [
                    ['product_id' => $activeProduct->id, 'quantity' => 1, 'unit_price' => 100.5],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.unit_price']);
    }

    public function test_financial_integrity_boundaries_and_client_totals_ignored(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'price' => 50000, 'is_active' => true]);

        // Client attempts to spoof totals, status, order_number, product_name, shop_id
        $response = $this->withToken($token)
            ->postJson('/api/orders', [
                'shop_id' => 99999,
                'order_number' => 'ORD-999999',
                'status' => 'delivered',
                'subtotal' => 1,
                'total' => 1,
                'customer_id' => $customer->id,
                'discount' => 100000, // equals subtotal -> total = 0
                'items' => [
                    [
                        'product_id' => $product->id,
                        'product_name' => 'Fake Name',
                        'product_sku' => 'FAKE-SKU',
                        'quantity' => 2,
                        'line_total' => 1,
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000001')
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.subtotal', 100000)
            ->assertJsonPath('order.discount', 100000)
            ->assertJsonPath('order.total', 0)
            ->assertJsonPath('order.items.0.product_name', $product->name)
            ->assertJsonPath('order.items.0.line_total', 100000);

        // Large integer boundary: 10,000,000,000 * 10,000 = 100,000,000,000,000 (within BIGINT UNSIGNED)
        $maxRes = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 10000,
                        'unit_price' => 10000000000,
                    ],
                ],
            ]);

        $maxRes->assertStatus(201)
            ->assertJsonPath('order.total', 100000000000000);
        $this->assertIsInt($maxRes->json('order.total'));
    }

    public function test_snapshots_remain_intact_after_product_edit_deactivation_and_soft_delete(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'نام اولیه محصول',
            'sku' => 'ORIG-SKU',
            'price' => 300000,
            'is_active' => true,
        ]);

        $orderId = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->assertStatus(201)
            ->json('order.id');

        // Rename, reprice, deactivate, and soft-delete the product
        $product->update([
            'name' => 'نام جدید محصول',
            'sku' => 'NEW-SKU',
            'price' => 999000,
            'is_active' => false,
        ]);
        $product->delete();

        $this->withToken($token)
            ->getJson("/api/orders/{$orderId}")
            ->assertStatus(200)
            ->assertJsonPath('order.items.0.product_id', $product->id)
            ->assertJsonPath('order.items.0.product_name', 'نام اولیه محصول')
            ->assertJsonPath('order.items.0.product_sku', 'ORIG-SKU')
            ->assertJsonPath('order.items.0.unit_price', 300000)
            ->assertJsonPath('order.items.0.line_total', 600000)
            ->assertJsonPath('order.total', 600000);
    }

    public function test_tenant_isolation_prevents_cross_shop_customer_product_and_order_access(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب');

        $customerA = Customer::factory()->create(['shop_id' => $shopA->id]);
        $productA = Product::factory()->create(['shop_id' => $shopA->id, 'price' => 10000, 'is_active' => true]);

        $customerB = Customer::factory()->create(['shop_id' => $shopB->id]);
        $productB = Product::factory()->create(['shop_id' => $shopB->id, 'price' => 10000, 'is_active' => true]);

        // Shop A cannot use Shop B's customer (same 422 error as nonexistent ID)
        $foreignCustomerRes = $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $customerB->id,
                'items' => [['product_id' => $productA->id, 'quantity' => 1]],
            ])
            ->assertStatus(422);

        $missingCustomerRes = $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => 999999,
                'items' => [['product_id' => $productA->id, 'quantity' => 1]],
            ])
            ->assertStatus(422);

        $this->assertSame($foreignCustomerRes->json(), $missingCustomerRes->json());

        // Shop A cannot use Shop B's product
        $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $customerA->id,
                'items' => [['product_id' => $productB->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.product_id']);

        // Create an order in Shop B
        $this->app['auth']->forgetGuards();
        $orderBId = $this->withToken($tokenB)
            ->postJson('/api/orders', [
                'customer_id' => $customerB->id,
                'items' => [['product_id' => $productB->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->json('order.id');

        // Shop A cannot list or view Shop B's order
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)
            ->getJson('/api/orders')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withToken($tokenA)
            ->getJson("/api/orders/{$orderBId}")
            ->assertStatus(404);
    }

    public function test_order_listing_filters_search_pagination_sorting_and_archived_customers(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $archivedCustomer = Customer::factory()->create(['shop_id' => $shopA->id, 'name' => 'مشتری آرشیوی']);
        $activeCustomer = Customer::factory()->create(['shop_id' => $shopA->id, 'name' => 'سارا کریمی']);
        $product = Product::factory()->create(['shop_id' => $shopA->id, 'price' => 100000, 'is_active' => true]);

        $order1Id = $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $archivedCustomer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->json('order.id');

        // Archive customer after order 1
        $archivedCustomer->delete();

        $order2Id = $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $activeCustomer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
            ])
            ->assertStatus(201)
            ->json('order.id');

        Order::where('id', $order2Id)->update(['status' => OrderStatus::Confirmed->value]);

        // Shop B order must not appear
        Order::factory()->create([
            'shop_id' => $shopB->id,
            'customer_id' => Customer::factory()->create(['shop_id' => $shopB->id])->id,
            'order_number' => 'ORD-000001',
        ]);

        // Newest-first sorting and archived customer still included
        $listRes = $this->withToken($tokenA)
            ->getJson('/api/orders?per_page=1&page=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order2Id)
            ->assertJsonPath('meta.total', 2);

        // Page 2 shows archived customer's order with customer details
        $this->withToken($tokenA)
            ->getJson('/api/orders?per_page=1&page=2')
            ->assertStatus(200)
            ->assertJsonPath('data.0.id', $order1Id)
            ->assertJsonPath('data.0.customer.name', 'مشتری آرشیوی');

        // Status filter
        $this->withToken($tokenA)
            ->getJson('/api/orders?status=confirmed')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order2Id);

        // Invalid status filter returns 422
        $this->withToken($tokenA)
            ->getJson('/api/orders?status=invalid_status')
            ->assertStatus(422);

        // Search by order_number and archived customer name
        $this->withToken($tokenA)
            ->getJson('/api/orders?search=ORD-000001')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order1Id);

        $this->withToken($tokenA)
            ->getJson('/api/orders?search=آرشیوی')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order1Id);

        // per_page clamped to max 100
        $this->withToken($tokenA)
            ->getJson('/api/orders?per_page=500')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100);
    }

    public function test_order_number_sequences_are_independent_per_shop_and_unique_constraint_enforced(): void
    {
        // Shop A created without pre-existing sequence row to verify safe auto-initialization
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف', withSequence: false);
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب', withSequence: true);

        $customerA = Customer::factory()->create(['shop_id' => $shopA->id]);
        $productA = Product::factory()->create(['shop_id' => $shopA->id, 'price' => 10000, 'is_active' => true]);

        $customerB = Customer::factory()->create(['shop_id' => $shopB->id]);
        $productB = Product::factory()->create(['shop_id' => $shopB->id, 'price' => 10000, 'is_active' => true]);

        $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $customerA->id,
                'items' => [['product_id' => $productA->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000001');

        $this->withToken($tokenA)
            ->postJson('/api/orders', [
                'customer_id' => $customerA->id,
                'items' => [['product_id' => $productA->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000002');

        // Shop B's sequence starts independently at ORD-000001
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)
            ->postJson('/api/orders', [
                'customer_id' => $customerB->id,
                'items' => [['product_id' => $productB->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.order_number', 'ORD-000001');

        // Database unique(shop_id, order_number) constraint prevents duplicates directly
        $this->expectException(UniqueConstraintViolationException::class);
        $dup = new Order();
        $dup->shop_id = $shopA->id;
        $dup->customer_id = $customerA->id;
        $dup->order_number = 'ORD-000001';
        $dup->status = OrderStatus::Pending;
        $dup->subtotal = 10000;
        $dup->discount = 0;
        $dup->total = 10000;
        $dup->save();
    }

    public function test_order_index_validates_search_per_page_and_escapes_like_wildcards(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $specialCustomer = Customer::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'مشتری %_\\تست',
        ]);
        $normalCustomer = Customer::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'مشتری عادی',
        ]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => true]);

        $specialOrderId = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $specialCustomer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(201)
            ->json('order.id');

        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $normalCustomer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(201);

        $this->withToken($token)
            ->getJson('/api/orders?search[]=foo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/orders?search='.str_repeat('a', 256))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/orders?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->withToken($token)
            ->getJson('/api/orders?per_page=0')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 1);

        $this->withToken($token)
            ->getJson('/api/orders?per_page=500')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100);

        foreach (['%', '_', '\\'] as $wildcard) {
            $this->withToken($token)
                ->getJson('/api/orders?search='.urlencode($wildcard))
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $specialOrderId);
        }
    }

    public function test_order_creation_rejects_more_than_200_items(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $items = [];
        for ($i = 1; $i <= 201; $i++) {
            $items[] = ['product_id' => $i, 'quantity' => 1];
        }

        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => $items,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);
    }

    public function test_create_order_service_protects_against_multiplication_and_subtotal_overflow(): void
    {
        [$user, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $maxPriceProduct = Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => PHP_INT_MAX,
            'is_active' => true,
        ]);

        // Multiplication overflow via HTTP when product price is PHP_INT_MAX and quantity is 2
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $maxPriceProduct->id, 'quantity' => 2],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertSame(0, Order::where('shop_id', $shop->id)->count());

        // Subtotal addition overflow via CreateOrderService
        $secondProduct = Product::factory()->create([
            'shop_id' => $shop->id,
            'price' => 100,
            'is_active' => true,
        ]);

        /** @var \App\Services\CreateOrderService $service */
        $service = app(\App\Services\CreateOrderService::class);

        try {
            $service->execute($shop, $user, [
                'customer_id' => $customer->id,
                'items' => [
                    ['product_id' => $maxPriceProduct->id, 'quantity' => 1, 'unit_price' => PHP_INT_MAX - 10],
                    ['product_id' => $secondProduct->id, 'quantity' => 1, 'unit_price' => 11],
                ],
            ]);
            $this->fail('Expected ValidationException for subtotal overflow was not thrown.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('items.1.quantity', $e->errors());
        }

        $this->assertSame(0, Order::where('shop_id', $shop->id)->count());
    }

    public function test_shopless_user_is_rejected_with_403_across_order_endpoints(): void
    {
        [, $shop] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => true]);
        $order = new Order();
        $order->shop_id = $shop->id;
        $order->customer_id = $customer->id;
        $order->order_number = 'ORD-000001';
        $order->status = OrderStatus::Pending;
        $order->subtotal = 10000;
        $order->discount = 0;
        $order->total = 10000;
        $order->save();

        $shoplessUser = User::factory()->create();
        $token = $shoplessUser->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/orders')->assertStatus(403);
        $this->withToken($token)->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(403);
        $this->withToken($token)->getJson("/api/orders/{$order->id}")->assertStatus(403);
    }

    public function test_order_additional_validation_edge_cases_and_missing_order(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'price' => 10000, 'is_active' => true]);

        // Empty items array
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        // new_customer validation & order notes max:2000
        $this->withToken($token)
            ->postJson('/api/orders', [
                'new_customer' => [
                    'name' => '',
                    'phone' => '',
                    'email' => 'not-an-email',
                    'address' => str_repeat('a', 1001),
                    'notes' => str_repeat('n', 2001),
                ],
                'notes' => str_repeat('o', 2001),
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'new_customer.name',
                'new_customer.phone',
                'new_customer.email',
                'new_customer.address',
                'new_customer.notes',
                'notes',
            ]);

        // Zero unit_price override is allowed (free item)
        $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 0]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.subtotal', 0)
            ->assertJsonPath('order.total', 0)
            ->assertJsonPath('order.items.0.line_total', 0);

        // Missing order ID returns 404
        $this->withToken($token)
            ->getJson('/api/orders/999999')
            ->assertStatus(404);
    }
}
