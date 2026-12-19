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
    public function before(User $user, string $ability): ?bool
    {
        if ($user->role === UserRole::SUPER_ADMIN || $user->hasRole(['super_admin', 'Super Admin'])) {
            return true;
        }

        return null;
    }

    private function isAdmin(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)
            || $user->hasRole(['super_admin', 'Super Admin', 'admin', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user)
            || $user->role === UserRole::DISTRIBUTOR
            || $user->hasRole(['distributor', 'Distributor']);
    }

    public function view(User $user, DistributorSale $sale): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return ($user->role === UserRole::DISTRIBUTOR || $user->hasRole(['distributor', 'Distributor']))
            && ! empty($user->distributor_id)
            && $sale->distributor_id === $user->distributor_id;
    }

    public function create(User $user): bool
    {
        return (($user->role === UserRole::DISTRIBUTOR || $user->hasRole(['distributor', 'Distributor'])) && ! empty($user->distributor_id))
            || $this->isAdmin($user);
    }

    public function update(User $user, DistributorSale $sale): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user, DistributorSale $sale): bool
    {
        return false;
    }
}
