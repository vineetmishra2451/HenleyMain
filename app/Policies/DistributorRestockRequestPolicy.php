<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\DistributorRestockRequest;
use App\Models\User;

class DistributorRestockRequestPolicy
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

    public function view(User $user, DistributorRestockRequest $request): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return ($user->role === UserRole::DISTRIBUTOR || $user->hasRole(['distributor', 'Distributor']))
            && ! empty($user->distributor_id)
            && $request->distributor_id === $user->distributor_id;
    }

    public function create(User $user): bool
    {
        return (($user->role === UserRole::DISTRIBUTOR || $user->hasRole(['distributor', 'Distributor'])) && ! empty($user->distributor_id))
            || $this->isAdmin($user);
    }

    public function update(User $user, DistributorRestockRequest $request): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user, DistributorRestockRequest $request): bool
    {
        return $this->isAdmin($user);
    }
}
