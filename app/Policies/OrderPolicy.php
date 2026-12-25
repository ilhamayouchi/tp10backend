<?php

namespace App\Policies;

use App\Models\{User, Order};

class OrderPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('USER') || $user->hasRole('ADMIN');
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasRole('ADMIN') || $user->client_id === $order->client_id;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasRole('ADMIN');
    }
}
