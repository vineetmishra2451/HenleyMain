<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\DistributorRestockRequest;
use App\Models\User;

class DistributorRestockRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN, UserRole::DISTRIBUTOR], true);
    }

    public function view(User $user, DistributorRestockRequest $request): bool
    {
        if (in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return true;
        }

        return $user->role === UserRole::DISTRIBUTOR
            && ! empty($user->distributor_id)
            && $request->distributor_id === $user->distributor_id;
    }

    public function create(User $user): bool
    {
        return ($user->role === UserRole::DISTRIBUTOR && ! empty($user->distributor_id))
            || in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function update(User $user, DistributorRestockRequest $request): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }

    public function delete(User $user, DistributorRestockRequest $request): bool
    {
        return in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true);
    }
}
