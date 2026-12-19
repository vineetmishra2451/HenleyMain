<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Distributor;
use App\Models\User;

class DistributorPolicy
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
        return $this->isAdmin($user);
    }

    public function view(User $user, Distributor $distributor): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, Distributor $distributor): bool
    {
        return $this->isAdmin($user);
    }

    public function delete(User $user, Distributor $distributor): bool
    {
        return $this->isAdmin($user);
    }
}
