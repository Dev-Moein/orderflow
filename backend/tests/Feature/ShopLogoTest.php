<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopLogoTest extends TestCase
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

    public function test_unauthenticated_and_shopless_users_are_rejected_for_logo_endpoints(): void
    {
        Storage::fake('local');

        $this->postJson('/api/shop/logo', [])->assertStatus(401);
        $this->deleteJson('/api/shop/logo')->assertStatus(401);

        $shopless = User::factory()->create();
        $token = $shopless->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->post('/api/shop/logo', ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertStatus(403);

        $this->withToken($token)
            ->deleteJson('/api/shop/logo')
            ->assertStatus(403);
    }

    public function test_owner_can_upload_png_jpg_and_webp_and_old_file_is_deleted_on_replace(): void
    {
        Storage::fake('local');
        [, $shop, $token] = $this->createUserWithShop();

        // 1. Upload PNG
        $pngRes = $this->withToken($token)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->image('my-brand-logo.png', 200, 200),
            ]);

        $pngRes->assertOk();
        $shop->refresh();
        $firstPath = $shop->logo_path;
        $this->assertNotNull($firstPath);
        $this->assertMatchesRegularExpression('/^logos\/[0-9a-f-]{36}\.png$/i', $firstPath);
        $this->assertStringNotContainsString('my-brand-logo', $firstPath);
        Storage::disk('local')->assertExists($firstPath);
        $pngRes->assertJsonPath('shop.logo_url', '/api/public/'.$firstPath);

        // 2. Replace with JPG -> old PNG must be deleted
        $jpegBytes = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        $jpgRes = $this->withToken($token)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->createWithContent('photo.jpg', $jpegBytes),
            ]);

        $jpgRes->assertOk();
        $shop->refresh();
        $secondPath = $shop->logo_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertMatchesRegularExpression('/^logos\/[0-9a-f-]{36}\.jpg$/i', $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // 3. Replace with WebP -> old JPG must be deleted
        $webpBytes = base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=');
        $webpRes = $this->withToken($token)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->createWithContent('brand.webp', $webpBytes),
            ]);

        $webpRes->assertOk();
        $shop->refresh();
        $thirdPath = $shop->logo_path;
        $this->assertNotNull($thirdPath);
        $this->assertMatchesRegularExpression('/^logos\/[0-9a-f-]{36}\.webp$/i', $thirdPath);
        Storage::disk('local')->assertMissing($secondPath);
        Storage::disk('local')->assertExists($thirdPath);
    }

    public function test_owner_can_delete_logo(): void
    {
        Storage::fake('local');
        [, $shop, $token] = $this->createUserWithShop();

        $this->withToken($token)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
            ])
            ->assertOk();

        $shop->refresh();
        $savedPath = $shop->logo_path;
        Storage::disk('local')->assertExists($savedPath);

        $deleteRes = $this->withToken($token)
            ->deleteJson('/api/shop/logo');

        $deleteRes->assertOk()
            ->assertJsonPath('shop.logo_url', null);

        $shop->refresh();
        $this->assertNull($shop->logo_path);
        Storage::disk('local')->assertMissing($savedPath);
    }

    public function test_rejects_svg_non_image_and_oversized_files(): void
    {
        Storage::fake('local');
        [, $shop, $token] = $this->createUserWithShop();

        // SVG must be rejected (XSS prevention)
        $this->withToken($token)
            ->postJson('/api/shop/logo', [
                'logo' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['logo']);

        // Non-image PDF must be rejected
        $this->withToken($token)
            ->postJson('/api/shop/logo', [
                'logo' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['logo']);

        // Oversized > 2048 KB must be rejected
        $this->withToken($token)
            ->postJson('/api/shop/logo', [
                'logo' => UploadedFile::fake()->image('huge.png')->size(2049),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['logo']);

        $shop->refresh();
        $this->assertNull($shop->logo_path);
    }

    public function test_tenant_isolation_prevents_touching_another_shops_logo(): void
    {
        Storage::fake('local');
        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB, $tokenB] = $this->createUserWithShop('فروشگاه ب');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->image('a.png', 100, 100),
            ])
            ->assertOk();

        $shopA->refresh();
        $shopAPath = $shopA->logo_path;

        // Shop B tries deleting or uploading with spoofed shop_id/id -> only affects Shop B
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)
            ->deleteJson('/api/shop/logo?shop_id='.$shopA->id)
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)
            ->post('/api/shop/logo', [
                'shop_id' => $shopA->id,
                'id' => $shopA->id,
                'logo' => UploadedFile::fake()->image('b.png', 100, 100),
            ])
            ->assertOk();

        $shopA->refresh();
        $shopB->refresh();
        $this->assertSame($shopAPath, $shopA->logo_path);
        Storage::disk('local')->assertExists($shopAPath);
        $this->assertNotSame($shopA->logo_path, $shopB->logo_path);
    }

    public function test_public_order_and_public_logo_route_serve_safely(): void
    {
        Storage::fake('local');
        [, $shop, $token] = $this->createUserWithShop('گالری نگین');

        $customer = Customer::factory()->create(['shop_id' => $shop->id]);
        $product = Product::factory()->create(['shop_id' => $shop->id, 'is_active' => true]);

        $orderRes = $this->withToken($token)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertStatus(201);

        $publicToken = $orderRes->json('order.public_token');

        // Without logo -> null
        $this->getJson("/api/public/orders/{$publicToken}")
            ->assertOk()
            ->assertJsonPath('order.logo_url', null);

        // Upload logo -> public order includes logo_url and public logo route serves with nosniff
        $uploadRes = $this->withToken($token)
            ->post('/api/shop/logo', [
                'logo' => UploadedFile::fake()->image('brand.png', 120, 120),
            ])
            ->assertOk();

        $logoUrl = $uploadRes->json('shop.logo_url');
        $this->assertNotNull($logoUrl);

        $this->getJson("/api/public/orders/{$publicToken}")
            ->assertOk()
            ->assertJsonPath('order.logo_url', $logoUrl);

        $logoResponse = $this->get($logoUrl);
        $logoResponse->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('max-age=86400', (string) $logoResponse->headers->get('Cache-Control'));

        // Path traversal / invalid filenames / unknown UUID must return 404
        $this->get('/api/public/logos/../../.env')->assertStatus(404);
        $this->get('/api/public/logos/not-a-uuid.png')->assertStatus(404);
        $this->get('/api/public/logos/11111111-1111-1111-1111-111111111111.svg')->assertStatus(404);
        $this->get('/api/public/logos/11111111-1111-1111-1111-111111111111.png')->assertStatus(404);
    }
}
