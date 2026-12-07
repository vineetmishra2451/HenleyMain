<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\Sales\Pages;

use App\Filament\Distributor\Resources\Sales\SaleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSales extends ListRecords
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Log New Sale')
                ->icon('heroicon-o-plus-circle'),
        ];
    }
}
