<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $shopId = $this->shopId();
        $this->authorize('viewAny', Customer::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $query = $request->boolean('archived')
            ? Customer::onlyTrashed()->where('shop_id', $shopId)
            : Customer::where('shop_id', $shopId);

        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('phone', 'like', "%{$escaped}%");
            });
        }

        $perPage = min(max((int) ($validated['per_page'] ?? 15), 1), 100);

        $customers = $query->orderByDesc('id')->paginate($perPage);

        return CustomerResource::collection($customers);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $shop = $this->currentShop();

        $customer = $shop->customers()->create($request->validated());

        return response()->json([
            'customer' => new CustomerResource($customer),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $customer = Customer::withTrashed()
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('view', $customer);

        return response()->json([
            'customer' => new CustomerResource($customer),
        ]);
    }

    public function update(UpdateCustomerRequest $request, int $id): JsonResponse
    {
        $customer = Customer::withTrashed()
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('update', $customer);

        $customer->update($request->validated());

        return response()->json([
            'customer' => new CustomerResource($customer->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $customer = Customer::where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('delete', $customer);

        $customer->delete();

        return response()->json([
            'message' => 'Customer archived successfully.',
        ]);
    }

    public function restore(int $id): JsonResponse
    {
        $customer = Customer::withTrashed()
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('restore', $customer);

        $customer->restore();

        return response()->json([
            'customer' => new CustomerResource($customer->fresh()),
        ]);
    }
}
