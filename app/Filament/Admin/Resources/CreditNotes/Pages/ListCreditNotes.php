<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CreditNotes\Pages;

use App\Filament\Admin\Resources\CreditNotes\CreditNoteResource;
use App\Models\CreditNote;
use App\Services\GstReportExportService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCreditNotes extends ListRecords
{
    protected static string $resource = CreditNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCreditNotesCsv')
                ->label('Export Credit Notes CSV')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('gray')
                ->form([
                    Select::make('financial_year')
                        ->label('Financial Year (Leave blank for All)')
                        ->options(fn (): array => CreditNote::query()->distinct()->orderByDesc('financial_year')->pluck('financial_year', 'financial_year')->all())
                        ->placeholder('All Financial Years'),
                ])
                ->action(fn (array $data): StreamedResponse => app(GstReportExportService::class)->streamCreditNotesCsv($data['financial_year'] ?? null)),
        ];
    }
}
