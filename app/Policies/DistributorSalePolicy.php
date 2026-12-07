<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\DistributorSale;
use App\Models\User;

/**
 * Distributors can view their own sales and create new sale entries,
 * but can NEVER edit or delete a submitted sale (must request void for Admin approval).
 */
class DistributorSalePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::DISTRIBUTOR], true);
    }

    public function view(User $user, DistributorSale $sale): bool
    {
        if (in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return true;
        }

        return $user->role === UserRole::DISTRIBUTOR
            && ! empty($user->distributor_id)
            && $sale->distributor_id === $user->distributor_id;
    }

    public function create(User $user): bool
    {
        return ($user->role === UserRole::DISTRIBUTOR && ! empty($user->distributor_id))
            || in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function update(User $user, DistributorSale $sale): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function delete(User $user, DistributorSale $sale): bool
    {
        return false;
    }
}
