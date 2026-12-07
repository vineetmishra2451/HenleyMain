<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\AssignedPieces\Pages;

use App\Filament\Distributor\Pages\ScanSell;
use App\Filament\Distributor\Resources\AssignedPieces\AssignedPieceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListAssignedPieces extends ListRecords
{
    protected static string $resource = AssignedPieceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openScanner')
                ->label('Open QR Scanner')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->url(fn (): string => ScanSell::getUrl()),
        ];
    }
}
