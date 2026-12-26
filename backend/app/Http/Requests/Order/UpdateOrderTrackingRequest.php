<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->shop !== null;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('tracking_code') && is_string($this->input('tracking_code'))) {
            $trimmed = trim($this->input('tracking_code'));
            $merged['tracking_code'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('shipping_address') && is_string($this->input('shipping_address'))) {
            $trimmed = trim($this->input('shipping_address'));
            $merged['shipping_address'] = $trimmed === '' ? null : $trimmed;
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
            'tracking_code' => ['nullable', 'string', 'max:100'],
            'shipping_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
