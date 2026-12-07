<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\AssignedInventory\Pages;

use App\Filament\Distributor\Resources\AssignedInventory\AssignedInventoryResource;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListAssignedInventory extends ListRecords
{
    protected static string $resource = AssignedInventoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logNewSale')
                ->label('Log New Sale')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->url(fn (): string => SaleResource::getUrl('create')),
        ];
    }
}
