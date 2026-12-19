<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Strictly scopes distributor-owned records to the authenticated distributor's ID.
 * Fails CLOSED (returns 0 rows) if a distributor user lacks a valid distributor_id.
 */
class DistributorScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        if ($user->role === UserRole::SUPER_ADMIN
            || $user->role === UserRole::ADMIN
            || $user->hasRole(['super_admin', 'Super Admin', 'admin', 'Admin'])) {
            return;
        }

        if ($user->role === UserRole::DISTRIBUTOR) {
            if (empty($user->distributor_id)) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($model->getTable() . '.distributor_id', $user->distributor_id);
        }
    }
}
