<?php

namespace App\Policies;

use App\Models\{User, Product};

class ProductPolicy
{
    public function viewAny(?User $user): bool { return true; }
    public function view(?User $user, Product $product): bool { return true; }
    public function create(User $user): bool { return $user->hasRole('ADMIN'); }
    public function update(User $user, Product $product): bool { return $user->hasRole('ADMIN'); }
    public function delete(User $user, Product $product): bool { return $user->hasRole('ADMIN'); }
}
