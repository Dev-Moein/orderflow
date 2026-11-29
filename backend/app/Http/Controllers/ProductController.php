<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $shopId = $this->shopId();
        $this->authorize('viewAny', Product::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $query = $request->boolean('archived')
            ? Product::onlyTrashed()->where('shop_id', $shopId)
            : Product::where('shop_id', $shopId);

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('sku', 'like', "%{$escaped}%");
            });
        }

        $perPage = min(max((int) ($validated['per_page'] ?? 15), 1), 100);

        $products = $query->orderByDesc('id')->paginate($perPage);

        return ProductResource::collection($products);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $shop = $this->currentShop();
        $validated = $request->validated();
        $validated['is_active'] = $validated['is_active'] ?? true;

        try {
            $product = $shop->products()->create($validated);
        } catch (UniqueConstraintViolationException $e) {
            $this->rethrowUnlessSkuUniqueViolation($e);
        }

        return response()->json([
            'product' => new ProductResource($product),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::withTrashed()
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('view', $product);

        return response()->json([
            'product' => new ProductResource($product),
        ]);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        $product = Product::withTrashed()
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('update', $product);

        try {
            $product->update($request->validated());
        } catch (UniqueConstraintViolationException $e) {
            $this->rethrowUnlessSkuUniqueViolation($e);
        }

        return response()->json([
            'product' => new ProductResource($product->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $product = Product::where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('delete', $product);

        $product->delete();

        return response()->json([
            'message' => 'Product archived successfully.',
        ]);
    }

    public function restore(int $id): JsonResponse
    {
        $shopId = $this->shopId();

        $product = Product::withTrashed()
            ->where('shop_id', $shopId)
            ->findOrFail($id);

        $this->authorize('restore', $product);

        if ($product->sku !== null && Product::where('shop_id', $shopId)->where('sku', $product->sku)->exists()) {
            throw ValidationException::withMessages([
                'sku' => [__('validation.unique', ['attribute' => 'sku'])],
            ]);
        }

        try {
            $product->restore();
        } catch (UniqueConstraintViolationException $e) {
            $this->rethrowUnlessSkuUniqueViolation($e);
        }

        return response()->json([
            'product' => new ProductResource($product->fresh()),
        ]);
    }

    private function rethrowUnlessSkuUniqueViolation(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'products_shop_active_sku_unique')) {
            throw ValidationException::withMessages([
                'sku' => [__('validation.unique', ['attribute' => 'sku'])],
            ]);
        }

        throw $exception;
    }
}
