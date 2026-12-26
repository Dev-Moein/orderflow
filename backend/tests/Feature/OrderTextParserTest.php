<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderTextParserTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithShop(string $shopName = 'فروشگاه تست'): array
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create(['name' => $shopName]);
        $token = $user->createToken('web')->plainTextToken;

        return [$user, $shop, $token];
    }

    public function test_unauthenticated_and_shopless_users_are_rejected(): void
    {
        $this->postJson('/api/orders/parse-text', ['text' => 'سلام تست'])
            ->assertStatus(401);

        $shoplessUser = User::factory()->create();
        $shoplessToken = $shoplessUser->createToken('web')->plainTextToken;

        $this->withToken($shoplessToken)
            ->postJson('/api/orders/parse-text', ['text' => 'سلام تست سفارش'])
            ->assertStatus(403);
    }

    public function test_returns_clean_persian_error_when_gemini_api_key_is_missing(): void
    {
        Http::fake();
        Config::set('services.gemini.api_key', '');

        [, , $token] = $this->createUserWithShop();

        $response = $this->withToken($token)
            ->postJson('/api/orders/parse-text', [
                'text' => 'سارا کریمی ۰۹۱۲۳۴۵۶۷۸۹ دو عدد شال نخی',
            ]);

        $response->assertStatus(503)
            ->assertJsonStructure(['message']);

        $this->assertStringContainsString('GEMINI_API_KEY', $response->json('message'));
        Http::assertNothingSent();
    }

    public function test_parses_order_text_scoped_to_active_shop_products_with_http_fake(): void
    {
        Config::set('services.gemini.api_key', 'test-gemini-key');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        [, $shopA, $tokenA] = $this->createUserWithShop('فروشگاه الف');
        [, $shopB] = $this->createUserWithShop('فروشگاه ب');

        $activeProduct = Product::factory()->create([
            'shop_id' => $shopA->id,
            'name' => 'شال نخی بهاره',
            'sku' => 'SHAWL-01',
            'price' => 250000,
            'is_active' => true,
        ]);

        Product::factory()->create([
            'shop_id' => $shopA->id,
            'name' => 'کلاه غیرفعال',
            'price' => 120000,
            'is_active' => false,
        ]);

        $otherShopProduct = Product::factory()->create([
            'shop_id' => $shopB->id,
            'name' => 'محصول فروشگاه دیگر',
            'price' => 999000,
            'is_active' => true,
        ]);

        $geminiJson = json_encode([
            'customer_name' => 'سارا کریمی',
            'customer_phone' => '۰۹۱۲۳۴۵۶۷۸۹',
            'shipping_address' => 'تهران، خیابان ولیعصر، پلاک ۱۰',
            'notes' => 'ارسال عصر',
            'items' => [
                [
                    'product_id' => $activeProduct->id,
                    'product_name' => 'شال نخی بهاره',
                    'quantity' => '۲',
                ],
                [
                    // Cross-tenant ID must NEVER resolve to shop B's product
                    'product_id' => $otherShopProduct->id,
                    'product_name' => 'محصول ناموجود در فروشگاه',
                    'quantity' => 1,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => "```json\n{$geminiJson}\n```"],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->withToken($tokenA)
            ->postJson('/api/orders/parse-text', [
                'text' => 'سلام سارا کریمی هستم ۰۹۱۲۳۴۵۶۷۸۹ تهران ولیعصر ۲ تا شال نخی بهاره',
            ]);

        $response->assertOk()
            ->assertJsonPath('parsed.customer_name', 'سارا کریمی')
            ->assertJsonPath('parsed.customer_phone', '09123456789')
            ->assertJsonPath('parsed.shipping_address', 'تهران، خیابان ولیعصر، پلاک ۱۰')
            ->assertJsonPath('parsed.notes', 'ارسال عصر')
            ->assertJsonCount(2, 'parsed.items')
            ->assertJsonPath('parsed.items.0.product_id', $activeProduct->id)
            ->assertJsonPath('parsed.items.0.unit_price', 250000)
            ->assertJsonPath('parsed.items.0.quantity', 2)
            ->assertJsonPath('parsed.items.0.matched', true)
            ->assertJsonPath('parsed.items.1.product_id', null)
            ->assertJsonPath('parsed.items.1.matched', false);

        Http::assertSent(function (Request $request) use ($activeProduct, $otherShopProduct): bool {
            $bodyText = (string) ($request->data()['contents'][0]['parts'][0]['text'] ?? '');

            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && str_contains($bodyText, $activeProduct->name)
                && ! str_contains($bodyText, 'کلاه غیرفعال')
                && ! str_contains($bodyText, $otherShopProduct->name);
        });
    }

    public function test_handles_gemini_rate_limit_gracefully(): void
    {
        Config::set('services.gemini.api_key', 'test-gemini-key');
        [, , $token] = $this->createUserWithShop();

        Http::fake([
            '*' => Http::response(['error' => ['message' => 'rate limited']], 429),
        ]);

        $this->withToken($token)
            ->postJson('/api/orders/parse-text', ['text' => 'سفارش جدید برای تست'])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    public function test_handles_gemini_malformed_json_gracefully(): void
    {
        Config::set('services.gemini.api_key', 'test-gemini-key');
        [, , $token] = $this->createUserWithShop();

        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'not-valid-json']]]],
                ],
            ], 200),
        ]);

        $this->withToken($token)
            ->postJson('/api/orders/parse-text', ['text' => 'سفارش جدید برای تست'])
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_handles_gemini_connection_error_gracefully(): void
    {
        Config::set('services.gemini.api_key', 'test-gemini-key');
        [, , $token] = $this->createUserWithShop();

        Http::fake(function () {
            throw new ConnectionException('Network unreachable');
        });

        $this->withToken($token)
            ->postJson('/api/orders/parse-text', ['text' => 'سفارش جدید برای تست'])
            ->assertStatus(502)
            ->assertJsonStructure(['message']);
    }

    public function test_parse_text_validates_input_length(): void
    {
        [, , $token] = $this->createUserWithShop();

        $this->withToken($token)
            ->postJson('/api/orders/parse-text', ['text' => 'ab'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['text']);
    }
}
