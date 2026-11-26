<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->shop !== null;
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->shop !== null && $customer->shop_id === $user->shop->id;
    }

    public function create(User $user): bool
    {
        return $user->shop !== null;
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->shop !== null
            && $customer->shop_id === $user->shop->id
            && ! $customer->trashed();
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->shop !== null
            && $customer->shop_id === $user->shop->id
            && ! $customer->trashed();
    }

    public function restore(User $user, Customer $customer): bool
    {
        return $user->shop !== null
            && $customer->shop_id === $user->shop->id
            && $customer->trashed();
    }
}
