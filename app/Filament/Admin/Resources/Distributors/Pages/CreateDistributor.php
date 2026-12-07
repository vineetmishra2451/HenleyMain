<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\Pages;

use App\Filament\Admin\Resources\Distributors\DistributorResource;
use App\Models\Distributor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use InvalidArgumentException;

class CreateDistributor extends CreateRecord
{
    protected static string $resource = DistributorResource::class;

    protected function afterCreate(): void
    {
        $rawState = $this->form->getRawState();
        $shouldCreateLogin = (bool) ($rawState['create_login_account'] ?? true);

        if (! $shouldCreateLogin) {
            return;
        }

        /** @var Distributor $distributor */
        $distributor = $this->record;
        $customPassword = isset($rawState['login_password']) && is_string($rawState['login_password']) && trim($rawState['login_password']) !== ''
            ? trim($rawState['login_password'])
            : null;

        try {
            $creds = DistributorResource::provisionDistributorLogin($distributor, $distributor->email, $customPassword);
        } catch (InvalidArgumentException $e) {
            Notification::make()
                ->title('Distributor Created, But Portal Login Needs a Unique Email')
                ->body($e->getMessage() . ' Use the "Portal Login" button to assign a unique login email.')
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title('Distributor Created & Portal Login Provisioned')
            ->body("Share with partner → Portal: {$creds['portal_url']} | Email: {$creds['email']} | Password: {$creds['password']}")
            ->success()
            ->persistent()
            ->send();
    }
}
