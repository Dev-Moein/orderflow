<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->shop !== null;
    }

    public function create(User $user): bool
    {
        return $user->shop !== null;
    }

    public function view(User $user, Order $order): bool
    {
        return $user->shop !== null && $order->shop_id === $user->shop->id;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->shop !== null && $order->shop_id === $user->shop->id;
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }
}
