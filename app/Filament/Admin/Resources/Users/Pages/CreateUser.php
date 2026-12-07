<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Enums\UserRole;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\Models\Role;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;

        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
            $user->save();
        }

        $roleName = match ($user->role) {
            UserRole::SUPER_ADMIN => 'super_admin',
            UserRole::ADMIN => 'admin',
            UserRole::VENDOR => 'vendor',
            UserRole::DISTRIBUTOR => 'distributor',
            default => null,
        };

        if ($roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $user->syncRoles([$roleName]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
