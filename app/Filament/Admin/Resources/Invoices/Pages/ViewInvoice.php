<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Invoices\Pages;

use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print A4 Invoice')
                ->icon('heroicon-m-printer')
                ->color('gray')
                ->url(fn (Invoice $record): string => route('billing.invoices.print', $record), shouldOpenInNewTab: true),
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('primary')
                ->url(fn (Invoice $record): string => route('billing.invoices.pdf', $record), shouldOpenInNewTab: true),
            Action::make('email')
                ->label('Email to Buyer')
                ->icon('heroicon-m-envelope')
                ->color('info')
                ->requiresConfirmation()
                ->action(function (Invoice $record): void {
                    if (! filled($record->buyer_email)) {
                        Notification::make()->title('No Buyer Email')->body('Add a buyer email before sending.')->warning()->send();

                        return;
                    }
                    $sent = app(InvoiceService::class)->sendInvoiceEmail($record);
                    Notification::make()
                        ->title($sent ? 'Invoice Emailed' : 'Email Delivery Failed')
                        ->body($sent ? "PDF sent to {$record->buyer_email}." : 'SMTP mail server may not be configured.')
                        ->{$sent ? 'success' : 'warning'}()
                        ->send();
                }),
            InvoiceResource::makeIssueCreditNoteAction(),
        ];
    }
}
