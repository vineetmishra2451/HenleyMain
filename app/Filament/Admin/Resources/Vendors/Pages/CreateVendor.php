<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vendors\Pages;

use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Models\Vendor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateVendor extends CreateRecord
{
    protected static string $resource = VendorResource::class;

    protected function afterCreate(): void
    {
        $rawState = $this->form->getRawState();
        $shouldCreateLogin = (bool) ($rawState['create_login_account'] ?? true);

        if (! $shouldCreateLogin) {
            return;
        }

        /** @var Vendor $vendor */
        $vendor = $this->record;
        $customPassword = isset($rawState['login_password']) && is_string($rawState['login_password']) && trim($rawState['login_password']) !== ''
            ? trim($rawState['login_password'])
            : null;

        try {
            $creds = VendorResource::provisionVendorLogin($vendor, $vendor->email, $customPassword);
        } catch (\InvalidArgumentException $e) {
            Notification::make()
                ->title('Vendor Created, But Portal Login Needs a Unique Email')
                ->body($e->getMessage() . ' Use the "Portal Login" button to assign a vendor login email.')
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title('Vendor Created & Portal Login Provisioned')
            ->body("Share with vendor → Portal: {$creds['portal_url']} | Email: {$creds['email']} | Password: {$creds['password']}")
            ->success()
            ->persistent()
            ->send();
    }
}
