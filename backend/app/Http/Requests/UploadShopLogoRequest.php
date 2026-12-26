<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadShopLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $shop = $user?->shop;

        return $user !== null && $shop !== null && $user->can('update', $shop);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
