<?php

namespace App\Http\Requests\Order;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('notes'))) {
            $merged['notes'] = trim($this->input('notes'));
        }

        if (is_string($this->input('tracking_code'))) {
            $trimmed = trim($this->input('tracking_code'));
            $merged['tracking_code'] = $trimmed === '' ? null : $trimmed;
        }

        if (is_string($this->input('shipping_address'))) {
            $trimmed = trim($this->input('shipping_address'));
            $merged['shipping_address'] = $trimmed === '' ? null : $trimmed;
        }

        $newCustomer = $this->input('new_customer');
        if (is_array($newCustomer)) {
            if (is_string($newCustomer['name'] ?? null)) {
                $newCustomer['name'] = trim($newCustomer['name']);
            }
            if (is_string($newCustomer['phone'] ?? null)) {
                $newCustomer['phone'] = trim($newCustomer['phone']);
            }
            if (is_string($newCustomer['email'] ?? null)) {
                $newCustomer['email'] = mb_strtolower(trim($newCustomer['email']));
            }
            if (is_string($newCustomer['address'] ?? null)) {
                $newCustomer['address'] = trim($newCustomer['address']);
            }
            if (is_string($newCustomer['notes'] ?? null)) {
                $newCustomer['notes'] = trim($newCustomer['notes']);
            }

            $merged['new_customer'] = $newCustomer;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'required_without:new_customer', 'prohibits:new_customer'],
            'new_customer' => ['nullable', 'array', 'required_without:customer_id', 'prohibits:customer_id'],
            'new_customer.name' => ['required_with:new_customer', 'string', 'max:255'],
            'new_customer.phone' => ['required_with:new_customer', 'string', 'max:30'],
            'new_customer.email' => ['nullable', 'string', 'email', 'max:255'],
            'new_customer.address' => ['nullable', 'string', 'max:1000'],
            'new_customer.notes' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:10000000000'],

            'discount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tracking_code' => ['nullable', 'string', 'max:100'],
            'shipping_address' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
