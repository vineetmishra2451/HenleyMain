<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\StockLedger\Pages;

use App\Filament\Distributor\Resources\StockLedger\StockLedgerResource;
use Filament\Resources\Pages\ListRecords;

class ListStockLedger extends ListRecords
{
    protected static string $resource = StockLedgerResource::class;
}
