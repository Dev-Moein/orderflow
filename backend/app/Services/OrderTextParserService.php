<?php

namespace App\Services;

use App\Exceptions\OrderTextParserException;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

class OrderTextParserService
{
    private const MAX_CATALOG_PRODUCTS = 200;

    private const MAX_QUANTITY = 10000;

    /**
     * Parse raw Persian order message using Gemini API scoped to a shop's active products.
     *
     * @return array{
     *     customer_name: string|null,
     *     customer_phone: string|null,
     *     shipping_address: string|null,
     *     notes: string|null,
     *     items: array<int, array{
     *         product_id: int|null,
     *         product_name: string,
     *         product_sku: string|null,
     *         unit_price: int|null,
     *         quantity: int,
     *         matched: bool
     *     }>
     * }
     */
    public function parse(Shop $shop, string $rawText): array
    {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            throw new OrderTextParserException(
                'کلید سرویس هوش مصنوعی (GEMINI_API_KEY) در تنظیمات سرور ثبت نشده است.',
                503,
            );
        }

        $model = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
        if ($model === '') {
            $model = 'gemini-3.5-flash-lite';
        }

        $baseUrl = rtrim(
            trim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta')),
            '/',
        );
        if ($baseUrl === '') {
            $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
        }

        $products = Product::where('shop_id', $shop->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->limit(self::MAX_CATALOG_PRODUCTS)
            ->get(['id', 'name', 'sku', 'price']);

        $endpoint = "{$baseUrl}/models/{$model}:generateContent";

        $prompt = $this->buildPrompt($rawText, $products);

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->acceptJson()
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } catch (ConnectionException) {
            throw new OrderTextParserException(
                'برقراری ارتباط با سرویس هوش مصنوعی انجام نشد. لطفاً چند لحظه دیگر دوباره تلاش کنید.',
                502,
            );
        } catch (Throwable) {
            throw new OrderTextParserException(
                'خطا در ارسال درخواست به سرویس هوش مصنوعی.',
                502,
            );
        }

        if ($response->status() === 429) {
            throw new OrderTextParserException(
                'محدودیت موقت تعداد درخواست سرویس هوش مصنوعی. لطفاً کمی بعد دوباره تلاش کنید.',
                429,
            );
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new OrderTextParserException(
                'کلید سرویس هوش مصنوعی معتبر نیست یا دسترسی آن مجاز نیست.',
                502,
            );
        }

        if ($response->status() === 404) {
            throw new OrderTextParserException(
                'مدل هوش مصنوعی تنظیم‌شده (GEMINI_MODEL) در دسترس نیست. لطفاً تنظیمات مدل را بررسی کنید.',
                502,
            );
        }

        if ($response->failed()) {
            throw new OrderTextParserException(
                'سرویس هوش مصنوعی پاسخ معتبری برنگرداند. لطفاً دوباره تلاش کنید.',
                502,
            );
        }

        $rawContent = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($rawContent) || trim($rawContent) === '') {
            throw new OrderTextParserException(
                'پاسخ دریافتی از هوش مصنوعی خالی بود. لطفاً متن واضح‌تری وارد کنید.',
                422,
            );
        }

        $decoded = $this->decodeJsonPayload($rawContent);
        if (! is_array($decoded)) {
            throw new OrderTextParserException(
                'پاسخ دریافتی از هوش مصنوعی ساختار معتبری نداشت. لطفاً دوباره تلاش کنید.',
                422,
            );
        }

        return $this->normalizeParsedResult($decoded, $products);
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function buildPrompt(string $rawText, Collection $products): string
    {
        $catalog = $products->map(fn (Product $product): array => [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => $product->price,
        ])->values()->all();

        $catalogJson = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return implode("\n", [
            'You are an order extraction assistant for an Iranian online shop.',
            'Extract customer and order information from the raw Persian message below and return ONLY valid JSON.',
            'Match ordered items against the provided active shop catalog whenever reasonably similar; set product_id to null if no catalog product matches.',
            'Normalize phone numbers to ASCII digits when present. Quantities must be positive integers.',
            'Required JSON schema:',
            '{"customer_name": string|null, "customer_phone": string|null, "shipping_address": string|null, "notes": string|null, "items": [{"product_id": integer|null, "product_name": string, "quantity": integer}]}',
            '',
            "Shop active catalog JSON: {$catalogJson}",
            '',
            'Customer message:',
            $rawText,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonPayload(string $rawContent): ?array
    {
        $trimmed = trim($rawContent);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $trimmed, $matches) === 1) {
            $trimmed = trim($matches[1]);
        }

        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @param  Collection<int, Product>  $products
     * @return array{
     *     customer_name: string|null,
     *     customer_phone: string|null,
     *     shipping_address: string|null,
     *     notes: string|null,
     *     items: array<int, array{
     *         product_id: int|null,
     *         product_name: string,
     *         product_sku: string|null,
     *         unit_price: int|null,
     *         quantity: int,
     *         matched: bool
     *     }>
     * }
     */
    private function normalizeParsedResult(array $decoded, Collection $products): array
    {
        $productsById = $products->keyBy('id');

        $customerName = $this->cleanNullableString($decoded['customer_name'] ?? null, 255);
        $customerPhone = $this->cleanPhone($decoded['customer_phone'] ?? null);
        $shippingAddress = $this->cleanNullableString($decoded['shipping_address'] ?? null, 1000);
        $notes = $this->cleanNullableString($decoded['notes'] ?? null, 2000);

        $rawItems = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $matchedById = [];
        $unmatched = [];

        foreach ($rawItems as $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }

            $quantity = $this->normalizeQuantity($rawItem['quantity'] ?? 1);
            $rawName = $this->cleanNullableString($rawItem['product_name'] ?? null, 255);

            $product = $this->resolveShopProduct($rawItem['product_id'] ?? null, $rawName, $productsById, $products);

            if ($product !== null) {
                if (isset($matchedById[$product->id])) {
                    $matchedById[$product->id]['quantity'] = min(
                        self::MAX_QUANTITY,
                        $matchedById[$product->id]['quantity'] + $quantity,
                    );
                } else {
                    $matchedById[$product->id] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'unit_price' => $product->price,
                        'quantity' => $quantity,
                        'matched' => true,
                    ];
                }
            } elseif ($rawName !== null) {
                $unmatched[] = [
                    'product_id' => null,
                    'product_name' => $rawName,
                    'product_sku' => null,
                    'unit_price' => null,
                    'quantity' => $quantity,
                    'matched' => false,
                ];
            }
        }

        return [
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'shipping_address' => $shippingAddress,
            'notes' => $notes,
            'items' => array_values(array_merge(array_values($matchedById), $unmatched)),
        ];
    }

    /**
     * @param  Collection<int, Product>  $productsById
     * @param  Collection<int, Product>  $products
     */
    private function resolveShopProduct(
        mixed $rawProductId,
        ?string $rawName,
        Collection $productsById,
        Collection $products,
    ): ?Product {
        if (is_int($rawProductId) || (is_string($rawProductId) && ctype_digit($this->normalizeDigits($rawProductId)))) {
            $id = (int) $this->normalizeDigits((string) $rawProductId);
            if ($productsById->has($id)) {
                return $productsById->get($id);
            }
        }

        if ($rawName === null) {
            return null;
        }

        $needle = mb_strtolower($rawName);

        foreach ($products as $product) {
            if (mb_strtolower(trim($product->name)) === $needle) {
                return $product;
            }
            if ($product->sku !== null && mb_strtolower(trim($product->sku)) === $needle) {
                return $product;
            }
        }

        foreach ($products as $product) {
            $productName = mb_strtolower(trim($product->name));
            if (mb_strlen($needle) >= 2 && (str_contains($productName, $needle) || str_contains($needle, $productName))) {
                return $product;
            }
        }

        return null;
    }

    private function normalizeQuantity(mixed $raw): int
    {
        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_float($raw)) {
            $value = (int) round($raw);
        } elseif (is_string($raw)) {
            $digits = $this->normalizeDigits(trim($raw));
            $value = ctype_digit($digits) ? (int) $digits : 1;
        } else {
            $value = 1;
        }

        return min(self::MAX_QUANTITY, max(1, $value));
    }

    private function cleanNullableString(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }

    private function cleanPhone(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = $this->normalizeDigits(trim($value));
        $cleaned = preg_replace('/[^\d+]/', '', $normalized) ?? '';

        if ($cleaned === '') {
            return null;
        }

        return mb_substr($cleaned, 0, 30);
    }

    private function normalizeDigits(string $input): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($arabic, $ascii, str_replace($persian, $ascii, $input));
    }
}
