<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->shop !== null;
    }

    public function view(User $user, Product $product): bool
    {
        return $user->shop !== null && $product->shop_id === $user->shop->id;
    }

    public function create(User $user): bool
    {
        return $user->shop !== null;
    }

    public function update(User $user, Product $product): bool
    {
        return $user->shop !== null
            && $product->shop_id === $user->shop->id
            && ! $product->trashed();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->shop !== null
            && $product->shop_id === $user->shop->id
            && ! $product->trashed();
    }

    public function restore(User $user, Product $product): bool
    {
        return $user->shop !== null
            && $product->shop_id === $user->shop->id
            && $product->trashed();
    }
}
