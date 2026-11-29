<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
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
        $this->getJson('/api/products')->assertStatus(401);
        $this->postJson('/api/products', ['name' => 'Test', 'price' => 10000])->assertStatus(401);
        $this->getJson('/api/products/1')->assertStatus(401);
        $this->putJson('/api/products/1', ['name' => 'Test', 'price' => 10000])->assertStatus(401);
        $this->deleteJson('/api/products/1')->assertStatus(401);
        $this->postJson('/api/products/1/restore')->assertStatus(401);
    }

    public function test_user_can_create_view_update_archive_and_restore_product(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        // Create
        $createResponse = $this->withToken($token)
            ->postJson('/api/products', [
                'name' => '  تی‌شرت نخی  ',
                'sku' => '  TSH-001  ',
                'price' => 450000,
                'description' => 'توضیحات محصول',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('product.name', 'تی‌شرت نخی')
            ->assertJsonPath('product.sku', 'TSH-001')
            ->assertJsonPath('product.price', 450000)
            ->assertJsonPath('product.is_active', true)
            ->assertJsonPath('product.deleted_at', null);

        $this->assertIsInt($createResponse->json('product.price'));

        $productId = $createResponse->json('product.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'shop_id' => $shop->id,
            'name' => 'تی‌شرت نخی',
            'sku' => 'TSH-001',
            'price' => 450000,
        ]);

        // View
        $this->withToken($token)
            ->getJson("/api/products/{$productId}")
            ->assertStatus(200)
            ->assertJsonPath('product.id', $productId);

        // Update
        $this->withToken($token)
            ->putJson("/api/products/{$productId}", [
                'name' => 'تی‌شرت نخی ویژه',
                'sku' => 'TSH-002',
                'price' => 520000,
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.name', 'تی‌شرت نخی ویژه')
            ->assertJsonPath('product.sku', 'TSH-002')
            ->assertJsonPath('product.price', 520000)
            ->assertJsonPath('product.is_active', false);

        // Soft delete
        $this->withToken($token)
            ->deleteJson("/api/products/{$productId}")
            ->assertStatus(200);

        $this->assertSoftDeleted('products', ['id' => $productId]);

        // Archived product cannot be updated or deleted through normal endpoints
        $this->withToken($token)
            ->putJson("/api/products/{$productId}", [
                'name' => 'ویرایش غیرمجاز',
                'price' => 100000,
            ])
            ->assertStatus(403);

        $this->withToken($token)
            ->deleteJson("/api/products/{$productId}")
            ->assertStatus(404);

        // Restore
        $this->withToken($token)
            ->postJson("/api/products/{$productId}/restore")
            ->assertStatus(200)
            ->assertJsonPath('product.deleted_at', null);

        $this->assertNotSoftDeleted('products', ['id' => $productId]);

        // Restoring an already-active product returns 403
        $this->withToken($token)
            ->postJson("/api/products/{$productId}/restore")
            ->assertStatus(403);
    }

    public function test_active_inactive_and_archived_filters_work(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $active = Product::factory()->create(['shop_id' => $shop->id, 'is_active' => true]);
        $inactive = Product::factory()->create(['shop_id' => $shop->id, 'is_active' => false]);
        $archived = Product::factory()->create(['shop_id' => $shop->id, 'is_active' => true]);
        $archived->delete();

        // Default list shows both active and inactive, excludes archived
        $this->withToken($token)
            ->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->withToken($token)
            ->getJson('/api/products?is_active=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->withToken($token)
            ->getJson('/api/products?is_active=0')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inactive->id);

        $this->withToken($token)
            ->getJson('/api/products?archived=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archived->id);
    }

    public function test_sku_uniqueness_across_shops_null_skus_and_reuse_after_soft_delete(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب');

        // Null / blank SKUs are allowed multiple times in the same shop
        $this->withToken($tokenA)
            ->postJson('/api/products', ['name' => 'محصول ۱', 'sku' => null, 'price' => 10000])
            ->assertStatus(201);
        $this->withToken($tokenA)
            ->postJson('/api/products', ['name' => 'محصول ۲', 'sku' => '   ', 'price' => 20000])
            ->assertStatus(201);

        // Create active product with SKU-100 in Shop A
        $resA = $this->withToken($tokenA)
            ->postJson('/api/products', ['name' => 'محصول الف', 'sku' => 'SKU-100', 'price' => 30000])
            ->assertStatus(201);
        $productAId = $resA->json('product.id');

        // Duplicate active SKU in Shop A is rejected (422)
        $this->withToken($tokenA)
            ->postJson('/api/products', ['name' => 'محصول تکراری', 'sku' => 'SKU-100', 'price' => 30000])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);

        // Same SKU in Shop B is allowed
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)
            ->postJson('/api/products', ['name' => 'محصول ب', 'sku' => 'SKU-100', 'price' => 30000])
            ->assertStatus(201);

        // Database-level unique constraint also rejects concurrent bypass directly
        $this->expectException(UniqueConstraintViolationException::class);
        $shopA->products()->create([
            'name' => 'Bypass Test',
            'sku' => 'SKU-100',
            'price' => 10000,
        ]);
    }

    public function test_sku_can_be_reused_after_soft_delete_and_restore_fails_on_conflict(): void
    {
        [, , $token] = $this->createUserWithShop();

        $firstId = $this->withToken($token)
            ->postJson('/api/products', ['name' => 'محصول اول', 'sku' => 'REUSE-1', 'price' => 50000])
            ->assertStatus(201)
            ->json('product.id');

        // Soft delete first product
        $this->withToken($token)
            ->deleteJson("/api/products/{$firstId}")
            ->assertStatus(200);

        // Reuse the same SKU for a new active product
        $this->withToken($token)
            ->postJson('/api/products', ['name' => 'محصول دوم', 'sku' => 'REUSE-1', 'price' => 60000])
            ->assertStatus(201);

        // Attempting to restore the first product must fail because REUSE-1 is now active
        $this->withToken($token)
            ->postJson("/api/products/{$firstId}/restore")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);

        $this->assertSoftDeleted('products', ['id' => $firstId]);
    }

    public function test_client_supplied_shop_id_cannot_spoof_ownership(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $productId = $this->withToken($tokenA)
            ->postJson('/api/products', [
                'shop_id' => $shopB->id,
                'name' => 'محصول',
                'price' => 15000,
            ])
            ->assertStatus(201)
            ->json('product.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'shop_id' => $shopA->id,
        ]);

        $this->withToken($tokenA)
            ->putJson("/api/products/{$productId}", [
                'shop_id' => $shopB->id,
                'name' => 'محصول ویرایش‌شده',
                'price' => 25000,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'shop_id' => $shopA->id,
        ]);
    }

    public function test_cross_tenant_read_update_delete_and_restore_are_isolated(): void
    {
        [, , $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $productB = Product::factory()->create(['shop_id' => $shopB->id, 'name' => 'محصول ب']);

        $this->withToken($tokenA)
            ->getJson('/api/products')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withToken($tokenA)
            ->getJson("/api/products/{$productB->id}")
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->putJson("/api/products/{$productB->id}", ['name' => 'هک', 'price' => 1000])
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->deleteJson("/api/products/{$productB->id}")
            ->assertStatus(404);

        $productB->delete();

        $this->withToken($tokenA)
            ->getJson('/api/products?archived=1')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withToken($tokenA)
            ->getJson("/api/products/{$productB->id}")
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->postJson("/api/products/{$productB->id}/restore")
            ->assertStatus(404);

        $this->assertSoftDeleted('products', [
            'id' => $productB->id,
            'shop_id' => $shopB->id,
        ]);
    }

    public function test_search_by_name_and_sku_and_pagination_work_within_shop(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        Product::factory()->create(['shop_id' => $shopA->id, 'name' => 'کیف چرمی', 'sku' => 'BAG-01']);
        Product::factory()->create(['shop_id' => $shopA->id, 'name' => 'کفش ورزشی', 'sku' => 'SHOE-02']);
        Product::factory()->create(['shop_id' => $shopA->id, 'name' => 'کلاه بافتنی', 'sku' => 'HAT-03']);
        Product::factory()->create(['shop_id' => $shopB->id, 'name' => 'کیف دیگر', 'sku' => 'BAG-99']);

        // Search by name
        $this->withToken($tokenA)
            ->getJson('/api/products?search=کیف')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'کیف چرمی');

        // Search by SKU
        $this->withToken($tokenA)
            ->getJson('/api/products?search=SHOE-02')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'SHOE-02');

        // Pagination
        $this->withToken($tokenA)
            ->getJson('/api/products?per_page=2&page=1')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_validation_rejects_invalid_and_float_prices(): void
    {
        [, , $token] = $this->createUserWithShop();

        $this->withToken($token)
            ->postJson('/api/products', [
                'name' => '',
                'price' => 1250.5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price']);

        $this->withToken($token)
            ->postJson('/api/products', [
                'name' => 'محصول',
                'price' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);

        $this->withToken($token)
            ->postJson('/api/products', [
                'name' => 'محصول',
                'price' => 10000000001,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);

        $this->withToken($token)
            ->postJson('/api/products', [
                'name' => 'محصول',
                'price' => -500,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    public function test_update_sku_preservation_trimming_clearing_and_conflict(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $productA = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'محصول الف',
            'sku' => 'KEEP-1',
            'price' => 100000,
        ]);

        Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'محصول ب',
            'sku' => 'TAKEN-2',
            'price' => 200000,
        ]);

        // Omitting sku preserves existing SKU
        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ویرایش‌شده',
                'price' => 120000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.sku', 'KEEP-1');

        // Retaining same SKU succeeds
        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ۲',
                'sku' => '  KEEP-1  ',
                'price' => 120000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.sku', 'KEEP-1');

        // Updating to another active product's SKU in same shop returns 422
        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ۲',
                'sku' => 'TAKEN-2',
                'price' => 120000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);

        // Clearing SKU with null works
        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ۲',
                'sku' => null,
                'price' => 120000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.sku', null);

        // Set SKU again then clear with empty string
        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ۲',
                'sku' => '  NEW-3  ',
                'price' => 120000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.sku', 'NEW-3');

        $this->withToken($token)
            ->putJson("/api/products/{$productA->id}", [
                'name' => 'محصول الف ۲',
                'sku' => '',
                'price' => 120000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('product.sku', null);
    }

    public function test_empty_is_active_and_combined_search_filters_work(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $activeBag = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'کیف فعال',
            'sku' => 'BAG-ACT',
            'is_active' => true,
        ]);

        Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'کیف غیرفعال',
            'sku' => 'BAG-INACT',
            'is_active' => false,
        ]);

        $archivedBag = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'کیف آرشیوی',
            'sku' => 'BAG-ARCH',
            'is_active' => true,
        ]);
        $archivedBag->delete();

        // Empty ?is_active= does not apply a filter
        $this->withToken($token)
            ->getJson('/api/products?is_active=')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Combined search + is_active=1
        $this->withToken($token)
            ->getJson('/api/products?search=کیف&is_active=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeBag->id);

        // Combined search + archived=1
        $this->withToken($token)
            ->getJson('/api/products?search=کیف&archived=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archivedBag->id);
    }

    public function test_product_index_validates_search_per_page_and_escapes_like_wildcards(): void
    {
        [, $shop, $token] = $this->createUserWithShop();

        $special = Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'پک 50%_ویژه\\1',
            'sku' => 'SPEC-1',
        ]);

        Product::factory()->create([
            'shop_id' => $shop->id,
            'name' => 'پک معمولی',
            'sku' => 'NORM-1',
        ]);

        $this->withToken($token)
            ->getJson('/api/products?search[]=foo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/products?search='.str_repeat('a', 256))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->withToken($token)
            ->getJson('/api/products?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->withToken($token)
            ->getJson('/api/products?per_page=0')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 1);

        $this->withToken($token)
            ->getJson('/api/products?per_page=500')
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100);

        foreach (['%', '_', '\\'] as $wildcard) {
            $this->withToken($token)
                ->getJson('/api/products?search='.urlencode($wildcard))
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $special->id);
        }
    }

    public function test_cross_tenant_product_update_with_own_duplicate_sku_returns_404_not_422(): void
    {
        [, $shopA, $tokenA] = $this->createUserWithShop();
        [, $shopB] = $this->createUserWithShop();

        Product::factory()->create([
            'shop_id' => $shopA->id,
            'sku' => 'SHOP-A-SKU',
        ]);

        $productB = Product::factory()->create([
            'shop_id' => $shopB->id,
            'sku' => 'SHOP-B-SKU',
        ]);

        $this->withToken($tokenA)
            ->putJson("/api/products/{$productB->id}", [
                'name' => 'Hijack Attempt',
                'sku' => 'SHOP-A-SKU',
                'price' => 50000,
            ])
            ->assertStatus(404);
    }

    public function test_shopless_user_is_rejected_with_403_across_product_endpoints(): void
    {
        [, $shop] = $this->createUserWithShop();
        $product = Product::factory()->create(['shop_id' => $shop->id]);

        $shoplessUser = User::factory()->create();
        $token = $shoplessUser->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/products')->assertStatus(403);
        $this->withToken($token)->postJson('/api/products', [
            'name' => 'Unauthorized',
            'price' => 10000,
        ])->assertStatus(403);
        $this->withToken($token)->getJson("/api/products/{$product->id}")->assertStatus(403);
        $this->withToken($token)->putJson("/api/products/{$product->id}", [
            'name' => 'Updated',
            'price' => 20000,
        ])->assertStatus(403);
        $this->withToken($token)->deleteJson("/api/products/{$product->id}")->assertStatus(403);
        $this->withToken($token)->postJson("/api/products/{$product->id}/restore")->assertStatus(403);

        $this->assertSame(1, Product::count());
    }

    public function test_inactive_product_creation_archived_product_show_and_update_validation(): void
    {
        [, , $token] = $this->createUserWithShop();

        $created = $this->withToken($token)
            ->postJson('/api/products', [
                'name' => 'محصول غیرفعال',
                'price' => 25000,
                'is_active' => false,
            ])
            ->assertStatus(201)
            ->assertJsonPath('product.is_active', false);

        $productId = $created->json('product.id');

        $this->withToken($token)
            ->putJson("/api/products/{$productId}", [
                'name' => 'محصول',
                'price' => 0,
                'description' => str_repeat('d', 2001),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price', 'description']);

        $this->withToken($token)
            ->putJson("/api/products/{$productId}", [
                'name' => 'محصول',
                'price' => 12.5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);

        $this->withToken($token)
            ->deleteJson("/api/products/{$productId}")
            ->assertStatus(200);

        $this->withToken($token)
            ->getJson("/api/products/{$productId}")
            ->assertStatus(200)
            ->assertJsonPath('product.id', $productId);
    }
}
