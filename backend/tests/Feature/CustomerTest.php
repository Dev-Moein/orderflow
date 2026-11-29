<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithShop(string $shopName = 'فروشگاه تست'): array
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => $shopName]);
        $token = $user->createToken('web')->plainTextToken;

        return [$user, $shop, $token];
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/customers')->assertStatus(401);
        $this->postJson('/api/customers', ['name' => 'Test', 'phone' => '09120000000'])->assertStatus(401);
        $this->getJson('/api/customers/1')->assertStatus(401);
        $this->putJson('/api/customers/1', ['name' => 'Test', 'phone' => '09120000000'])->assertStatus(401);
        $this->deleteJson('/api/customers/1')->assertStatus(401);
        $this->postJson('/api/customers/1/restore')->assertStatus(401);
    }

    public function test_user_can_create_view_update_archive_and_restore_customer(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        // Create
        $createResponse = $this->withToken($token)
            ->postJson('/api/customers', [
                'name' => '  زهرا حسینی  ',
                'phone' => ' 09121112233 ',
                'email' => ' Zahra@Example.com ',
                'address' => 'تهران',
                'notes' => 'مشتری ویژه',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('customer.name', 'زهرا حسینی')
            ->assertJsonPath('customer.phone', '09121112233')
            ->assertJsonPath('customer.email', 'zahra@example.com')
            ->assertJsonPath('customer.deleted_at', null);

        $customerId = $createResponse->json('customer.id');

        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'shop_id' => $shop->id,
            'name' => 'زهرا حسینی',
        ]);

        // View
        $this->withToken($token)
            ->getJson("/api/customers/{$customerId}")
            ->assertStatus(200)
            ->assertJsonPath('customer.id', $customerId);

        // Update
        $this->withToken($token)
            ->putJson("/api/customers/{$customerId}", [
                'name' => 'زهرا حسینی مقدم',
                'phone' => '09129998877',
                'email' => null,
            ])
            ->assertStatus(200)
            ->assertJsonPath('customer.name', 'زهرا حسینی مقدم')
            ->assertJsonPath('customer.phone', '09129998877');

        // Soft delete (archive)
        $this->withToken($token)
            ->deleteJson("/api/customers/{$customerId}")
            ->assertStatus(200);

        $this->assertSoftDeleted('customers', ['id' => $customerId]);

        // Archived customer still viewable via show
        $this->withToken($token)
            ->getJson("/api/customers/{$customerId}")
            ->assertStatus(200)
            ->assertJsonPath('customer.id', $customerId);

        // Archived customer cannot be updated normally
        $this->withToken($token)
            ->putJson("/api/customers/{$customerId}", [
                'name' => 'تلاش ویرایش',
                'phone' => '09120000000',
            ])
            ->assertStatus(403);

        // Restore
        $this->withToken($token)
            ->postJson("/api/customers/{$customerId}/restore")
            ->assertStatus(200)
            ->assertJsonPath('customer.deleted_at', null);

        $this->assertNotSoftDeleted('customers', ['id' => $customerId]);
    }

    public function test_archived_customers_are_excluded_from_default_listing(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $active = Customer::factory()->create(['shop_id' => $shop->id, 'name' => 'مشتری فعال']);
        $archived = Customer::factory()->create(['shop_id' => $shop->id, 'name' => 'مشتری آرشیوشده']);
        $archived->delete();

        $this->withToken($token)
            ->getJson('/api/customers')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->withToken($token)
            ->getJson('/api/customers?archived=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archived->id);
    }

    public function test_duplicate_phone_numbers_are_allowed(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $this->withToken($token)
            ->postJson('/api/customers', ['name' => 'مشتری ۱', 'phone' => '09121234567'])
            ->assertStatus(201);

        $this->withToken($token)
            ->postJson('/api/customers', ['name' => 'مشتری ۲', 'phone' => '09121234567'])
            ->assertStatus(201);

        $this->assertSame(2, Customer::where('shop_id', $shop->id)->where('phone', '09121234567')->count());
    }

    public function test_client_supplied_shop_id_cannot_spoof_ownership(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $response = $this->withToken($tokenA)
            ->postJson('/api/customers', [
                'shop_id' => $shopB->id,
                'name' => 'مشتری جعلی',
                'phone' => '09120001122',
            ]);

        $response->assertStatus(201);
        $customerId = $response->json('customer.id');

        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'shop_id' => $shopA->id,
        ]);

        // Update cannot move customer to Shop B
        $this->withToken($tokenA)
            ->putJson("/api/customers/{$customerId}", [
                'shop_id' => $shopB->id,
                'name' => 'مشتری جعلی',
                'phone' => '09120001122',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'shop_id' => $shopA->id,
        ]);
    }

    public function test_cross_tenant_read_update_delete_and_restore_are_isolated(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب');

        $customerB = Customer::factory()->create(['shop_id' => $shopB->id, 'name' => 'مشتری ب']);

        // Shop A cannot list, view, update, or delete Shop B's active customer
        $this->withToken($tokenA)
            ->getJson('/api/customers')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withToken($tokenA)
            ->getJson("/api/customers/{$customerB->id}")
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->putJson("/api/customers/{$customerB->id}", ['name' => 'هک', 'phone' => '09120000000'])
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->deleteJson("/api/customers/{$customerB->id}")
            ->assertStatus(404);

        // Archive Shop B's customer
        $customerB->delete();

        // Shop A cannot view or restore Shop B's archived customer even via withTrashed endpoints
        $this->withToken($tokenA)
            ->getJson('/api/customers?archived=1')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withToken($tokenA)
            ->getJson("/api/customers/{$customerB->id}")
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->postJson("/api/customers/{$customerB->id}/restore")
            ->assertStatus(404);

        // Shop B's customer remains archived under Shop B
        $this->assertSoftDeleted('customers', [
            'id' => $customerB->id,
            'shop_id' => $shopB->id,
        ]);
    }

    public function test_search_and_pagination_work_within_shop(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        Customer::factory()->create(['shop_id' => $shopA->id, 'name' => 'آرش نادری', 'phone' => '09121110001']);
        Customer::factory()->create(['shop_id' => $shopA->id, 'name' => 'بهرام علوی', 'phone' => '09122220002']);
        Customer::factory()->create(['shop_id' => $shopA->id, 'name' => 'پویا کریمی', 'phone' => '09123330003']);
        // Matching name in Shop B must never appear in Shop A's search
        Customer::factory()->create(['shop_id' => $shopB->id, 'name' => 'آرش تستی', 'phone' => '09121119999']);

        // Search by name
        $this->withToken($tokenA)
            ->getJson('/api/customers?search=آرش')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'آرش نادری');

        // Search by phone
        $this->withToken($tokenA)
            ->getJson('/api/customers?search=2220002')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'بهرام علوی');

        // Pagination
        $this->withToken($tokenA)
            ->getJson('/api/customers?per_page=2&page=1')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_validation_and_missing_records_return_expected_errors(): void
    {
        [, , $token] = $this->createUserWithShop();

        $this->withToken($token)
            ->postJson('/api/customers', [
                'name' => '',
                'phone' => str_repeat('9', 31),
                'email' => 'not-an-email',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone', 'email']);

        $this->withToken($token)
            ->getJson('/api/customers/999999')
            ->assertStatus(404);
    }

    public function test_restoring_already_active_customer_returns_forbidden(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $this->withToken($token)
            ->postJson("/api/customers/{$customer->id}/restore")
            ->assertStatus(403);

        $this->assertNotSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_customer_index_validates_search_per_page_and_escapes_like_wildcards(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $special = Customer::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'مشتری 100%_ویژه\\تست',
            'phone' => '09120001111',
        ]);

        Customer::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'مشتری عادی',
            'phone' => '09120002222',
        ]);

        $this->withToken($token)
            ->getJson('/api/customers?search[]=foo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/customers?search='.str_repeat('a', 256))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/customers?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->withToken($token)
            ->getJson('/api/customers?per_page=0')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 1);

        $this->withToken($token)
            ->getJson('/api/customers?per_page=500')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100);

        foreach (['%', '_', '\\'] as $wildcard) {
            $this->withToken($token)
                ->getJson('/api/customers?search='.urlencode($wildcard))
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $special->id);
        }
    }

    public function test_shopless_user_is_rejected_with_403_across_customer_endpoints(): void
    {
        [, $shop] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $shoplessUser = User::factory()->create();
        $token = $shoplessUser->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/customers')->assertStatus(403);
        $this->withToken($token)->postJson('/api/customers', [
            'name' => 'Unauthorized',
            'phone' => '09120000000',
        ])->assertStatus(403);
        $this->withToken($token)->getJson("/api/customers/{$customer->id}")->assertStatus(403);
        $this->withToken($token)->putJson("/api/customers/{$customer->id}", [
            'name' => 'Updated',
            'phone' => '09120000001',
        ])->assertStatus(403);
        $this->withToken($token)->deleteJson("/api/customers/{$customer->id}")->assertStatus(403);
        $this->withToken($token)->postJson("/api/customers/{$customer->id}/restore")->assertStatus(403);

        $this->assertSame(1, Customer::count());
    }

    public function test_customer_update_validation_and_deleting_already_archived_customer(): void
    {
        [, $shop, $token] = $this->createUserWithShop();
        $customer = Customer::factory()->create(['shop_id' => $shop->id]);

        $this->withToken($token)
            ->putJson("/api/customers/{$customer->id}", [
                'name' => '',
                'phone' => str_repeat('9', 31),
                'email' => 'bad-email',
                'address' => str_repeat('a', 1001),
                'notes' => str_repeat('n', 2001),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone', 'email', 'address', 'notes']);

        $customer->delete();

        $this->withToken($token)
            ->deleteJson("/api/customers/{$customer->id}")
            ->assertStatus(404);
    }
}
