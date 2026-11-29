<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || $user->shop === null) {
            return false;
        }

        $product = Product::withTrashed()
            ->where('shop_id', $user->shop->id)
            ->findOrFail((int) $this->route('id'));

        return $user->can('update', $product);
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'description' => is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description'),
        ];

        if ($this->exists('sku')) {
            $sku = $this->input('sku');
            $normalizedSku = is_string($sku) ? trim($sku) : $sku;
            $merged['sku'] = $normalizedSku === '' ? null : $normalizedSku;
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $shopId = $this->user()?->shop?->id;
        $productId = $this->route('id');

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku')
                    ->where('shop_id', $shopId)
                    ->whereNull('deleted_at')
                    ->ignore($productId),
            ],
            'price' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
