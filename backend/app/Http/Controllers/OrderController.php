<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\OrderTextParserException;
use App\Http\Requests\Order\ParseOrderTextRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Http\Requests\Order\UpdateOrderTrackingRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\CreateOrderService;
use App\Services\OrderTextParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $shopId = $this->shopId();
        $this->authorize('viewAny', Order::class);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(OrderStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $query = Order::with(['customer', 'items'])
            ->where('shop_id', $shopId);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($escaped, $shopId): void {
                $q->where('order_number', 'like', "%{$escaped}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($escaped, $shopId): void {
                        $customerQuery->withTrashed()
                            ->where('shop_id', $shopId)
                            ->where('name', 'like', "%{$escaped}%");
                    });
            });
        }

        $perPage = min(max((int) ($validated['per_page'] ?? 15), 1), 100);

        $orders = $query->orderByDesc('id')->paginate($perPage);

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request, CreateOrderService $createOrderService): JsonResponse
    {
        $order = $createOrderService->execute(
            $this->currentShop(),
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'order' => new OrderResource($order),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $order = Order::with([
            'customer',
            'items',
            'statusHistories' => fn ($query) => $query->orderBy('id'),
            'statusHistories.changedBy',
        ])
            ->where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('view', $order);

        return response()->json([
            'order' => new OrderResource($order),
        ]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $shopId = $this->shopId();
        $validated = $request->validated();
        $newStatus = OrderStatus::from($validated['status']);
        $actor = $request->user();

        $order = DB::transaction(function () use ($shopId, $id, $newStatus, $validated, $actor): Order {
            $order = Order::where('shop_id', $shopId)
                ->lockForUpdate()
                ->findOrFail($id);

            $this->authorize('update', $order);

            $oldStatus = $order->status;

            if (! $oldStatus->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Order status cannot transition from {$oldStatus->value} to {$newStatus->value}."],
                ]);
            }

            $order->status = $newStatus;
            $order->save();

            $order->statusHistories()->create([
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'changed_by' => $actor->id,
                'note' => $validated['note'] ?? null,
            ]);

            return $order->load([
                'customer',
                'items',
                'statusHistories' => fn ($query) => $query->orderBy('id'),
                'statusHistories.changedBy',
            ]);
        });

        return response()->json([
            'order' => new OrderResource($order),
        ]);
    }

    public function parseText(ParseOrderTextRequest $request, OrderTextParserService $parser): JsonResponse
    {
        try {
            $parsed = $parser->parse(
                $this->currentShop(),
                $request->validated('text'),
            );
        } catch (OrderTextParserException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json([
            'parsed' => $parsed,
        ]);
    }

    public function updateTracking(UpdateOrderTrackingRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $order = Order::where('shop_id', $this->shopId())
            ->findOrFail($id);

        $this->authorize('update', $order);

        $order->tracking_code = $validated['tracking_code'] ?? null;
        if (array_key_exists('shipping_address', $validated)) {
            $order->shipping_address = $validated['shipping_address'];
        }
        $order->save();

        $order->load([
            'customer',
            'items',
            'statusHistories' => fn ($query) => $query->orderBy('id'),
            'statusHistories.changedBy',
        ]);

        return response()->json([
            'order' => new OrderResource($order),
        ]);
    }
}
