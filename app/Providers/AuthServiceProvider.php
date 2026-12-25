<?php

namespace App\Providers;

use App\Models\{Product, Order, User};
use App\Policies\{ProductPolicy, OrderPolicy};
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [Product::class => ProductPolicy::class, Order::class => OrderPolicy::class];

    public function boot(): void
    {
        Gate::define('admin-only', fn (User $user) => $user->hasRole('ADMIN'));
    }
}
