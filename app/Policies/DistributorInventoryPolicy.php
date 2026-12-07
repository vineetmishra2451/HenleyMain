<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\DistributorInventory;
use App\Models\User;

/**
 * Distributors/Stores/Salespeople hold strictly READ-ONLY access to their assigned inventory.
 * Only Admins can assign, recall, or modify distributor stock via DistributorInventoryService.
 */
class DistributorInventoryPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::DISTRIBUTOR], true);
    }

    public function view(User $user, DistributorInventory $inventory): bool
    {
        if (in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return true;
        }

        return $user->role === UserRole::DISTRIBUTOR
            && ! empty($user->distributor_id)
            && $inventory->distributor_id === $user->distributor_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function update(User $user, DistributorInventory $inventory): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function delete(User $user, DistributorInventory $inventory): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }
}
