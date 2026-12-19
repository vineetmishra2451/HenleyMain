<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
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
        return $this->isAdmin($user) || $user->role === UserRole::VENDOR;
    }

    public function view(User $user, Shipment $shipment): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        if ($user->role === UserRole::VENDOR) {
            return $shipment->vendor_id === $user->vendor_id;
        }

        return $shipment->order?->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user) || $user->role === UserRole::VENDOR;
    }

    public function update(User $user, Shipment $shipment): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        if ($user->role === UserRole::VENDOR) {
            return $shipment->vendor_id === $user->vendor_id;
        }

        return false;
    }

    public function delete(User $user, Shipment $shipment): bool
    {
        return $this->isAdmin($user);
    }
}
