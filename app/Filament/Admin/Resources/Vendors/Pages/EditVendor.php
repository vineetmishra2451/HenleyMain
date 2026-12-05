<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vendors\Pages;

use App\Filament\Admin\Resources\Vendors\VendorResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class EditVendor extends EditRecord
{
    protected static string $resource = VendorResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Partner Details';
    }

    public function getContentTabIcon(): string | BackedEnum | Htmlable | null
    {
        return Heroicon::OutlinedBuildingStorefront;
    }

    protected function getHeaderActions(): array
    {
        return [
            VendorResource::makeProvisionLoginAction(fn () => $this->record),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
