<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    protected function currentShop(): Shop
    {
        $user = auth()->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $shop = $user->shop;

        if (! $shop) {
            abort(403, 'No shop is associated with this account.');
        }

        return $shop;
    }

    protected function shopId(): int
    {
        return $this->currentShop()->id;
    }

    protected function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
