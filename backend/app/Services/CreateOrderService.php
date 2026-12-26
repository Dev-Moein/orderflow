<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderNumberSequence;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrderService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Shop $shop, User $actor, array $data): Order
    {
        return DB::transaction(function () use ($shop, $actor, $data): Order {
            $customer = $this->resolveCustomer($shop, $data);
            [$itemSnapshots, $subtotal] = $this->buildItemSnapshots($shop, $data['items']);

            $discount = (int) ($data['discount'] ?? 0);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => ['The discount may not be greater than the subtotal.'],
                ]);
            }

            $total = $subtotal - $discount;
            $orderNumber = $this->nextOrderNumber($shop->id);

            $order = new Order();
            $order->shop_id = $shop->id;
            $order->customer_id = $customer->id;
            $order->order_number = $orderNumber;
            $order->status = OrderStatus::Pending;
            $order->subtotal = $subtotal;
            $order->discount = $discount;
            $order->total = $total;
            $order->notes = $data['notes'] ?? null;
            $order->tracking_code = $data['tracking_code'] ?? null;
            $order->shipping_address = $data['shipping_address'] ?? null;
            $order->save();

            $order->items()->createMany($itemSnapshots);

            $order->statusHistories()->create([
                'old_status' => null,
                'new_status' => OrderStatus::Pending,
                'changed_by' => $actor->id,
                'note' => null,
            ]);

            return $order->load([
                'customer',
                'items',
                'statusHistories.changedBy',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(Shop $shop, array $data): Customer
    {
        if (isset($data['new_customer'])) {
            return $shop->customers()->create($data['new_customer']);
        }

        $customer = Customer::where('shop_id', $shop->id)
            ->whereNull('deleted_at')
            ->find($data['customer_id']);

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_id' => [__('validation.exists', ['attribute' => 'customer_id'])],
            ]);
        }

        return $customer;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function buildItemSnapshots(Shop $shop, array $items): array
    {
        $productIds = array_column($items, 'product_id');

        $products = Product::where('shop_id', $shop->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $snapshots = [];
        $subtotal = 0;

        foreach ($items as $index => $item) {
            /** @var Product|null $product */
            $product = $products->get($item['product_id']);

            if (! $product) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => [__('validation.exists', ['attribute' => 'product_id'])],
                ]);
            }

            $unitPrice = array_key_exists('unit_price', $item) && $item['unit_price'] !== null
                ? (int) $item['unit_price']
                : $product->price;

            $quantity = (int) $item['quantity'];

            if ($unitPrice < 0 || $quantity < 1) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => ['The item quantity and unit price must be valid non-negative integers.'],
                ]);
            }

            if ($unitPrice > 0 && $quantity > intdiv(PHP_INT_MAX, $unitPrice)) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => ['The item line total exceeds the maximum allowed amount.'],
                ]);
            }

            $lineTotal = $unitPrice * $quantity;

            if ($lineTotal > PHP_INT_MAX - $subtotal) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => ['The order subtotal exceeds the maximum allowed amount.'],
                ]);
            }

            $subtotal += $lineTotal;

            $snapshots[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'line_total' => $lineTotal,
            ];
        }

        return [$snapshots, $subtotal];
    }

    private function nextOrderNumber(int $shopId): string
    {
        $sequence = OrderNumberSequence::where('shop_id', $shopId)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            try {
                $seq = new OrderNumberSequence();
                $seq->shop_id = $shopId;
                $seq->last_number = 0;
                $seq->save();
            } catch (UniqueConstraintViolationException) {
                // Another concurrent transaction initialized the sequence row first
            }

            $sequence = OrderNumberSequence::where('shop_id', $shopId)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $nextNumber = $sequence->last_number + 1;
        $sequence->last_number = $nextNumber;
        $sequence->save();

        return sprintf('ORD-%06d', $nextNumber);
    }
}
