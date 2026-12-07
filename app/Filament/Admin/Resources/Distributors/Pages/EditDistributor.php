<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\Pages;

use App\Filament\Admin\Resources\Distributors\DistributorResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class EditDistributor extends EditRecord
{
    protected static string $resource = DistributorResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Profile & Settings';
    }

    public function getContentTabIcon(): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedUserGroup;
    }

    protected function getHeaderActions(): array
    {
        return [
            DistributorResource::makeAssignStockAction(fn () => $this->record),
            DistributorResource::makeProvisionLoginAction(fn () => $this->record),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
