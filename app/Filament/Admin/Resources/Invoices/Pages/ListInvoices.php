<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Invoices\Pages;

use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Services\GstReportExportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        $fyOptions = fn (): array => Invoice::query()
            ->distinct()
            ->orderByDesc('financial_year')
            ->pluck('financial_year', 'financial_year')
            ->all();

        return [
            CreateAction::make()
                ->label('New B2B / B2C Invoice')
                ->icon('heroicon-m-plus'),
            Action::make('exportGstr1Excel')
                ->label('Export GSTR-1 Excel (.xls)')
                ->icon('heroicon-m-table-cells')
                ->color('success')
                ->modalHeading('Export GSTR-1 & GST Sales Workbook (.xls)')
                ->modalDescription('Generates a multi-sheet Excel workbook with All Invoices, GSTR-1 B2B, GSTR-1 B2C, HSN Summary, Credit Notes, and Vendor-Wise Summary.')
                ->form([
                    Select::make('financial_year')
                        ->label('Financial Year (Leave blank for All)')
                        ->options($fyOptions)
                        ->placeholder('All Financial Years'),
                ])
                ->action(fn (array $data): StreamedResponse => app(GstReportExportService::class)->streamGstr1Excel($data['financial_year'] ?? null)),
            Action::make('exportGstCsv')
                ->label('Export GST CSV')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('gray')
                ->modalHeading('Export GST Sales Report (CSV)')
                ->form([
                    Select::make('financial_year')
                        ->label('Financial Year (Leave blank for All)')
                        ->options($fyOptions)
                        ->placeholder('All Financial Years'),
                    Select::make('invoice_type')
                        ->label('Invoice Type')
                        ->options([
                            'b2b' => 'B2B Only',
                            'b2c' => 'B2C Only',
                        ])
                        ->placeholder('All (B2B + B2C)'),
                ])
                ->action(fn (array $data): StreamedResponse => app(GstReportExportService::class)->streamInvoicesCsv(
                    $data['financial_year'] ?? null,
                    $data['invoice_type'] ?? null,
                )),
        ];
    }
}
