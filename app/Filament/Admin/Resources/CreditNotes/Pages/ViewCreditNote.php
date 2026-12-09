<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CreditNotes\Pages;

use App\Filament\Admin\Resources\CreditNotes\CreditNoteResource;
use App\Models\CreditNote;
use App\Services\InvoiceService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewCreditNote extends ViewRecord
{
    protected static string $resource = CreditNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print Credit Note')
                ->icon('heroicon-m-printer')
                ->color('gray')
                ->url(fn (CreditNote $record): string => route('billing.credit-notes.print', $record), shouldOpenInNewTab: true),
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('primary')
                ->url(fn (CreditNote $record): string => route('billing.credit-notes.pdf', $record), shouldOpenInNewTab: true),
            Action::make('email')
                ->label('Email to Buyer')
                ->icon('heroicon-m-envelope')
                ->color('info')
                ->requiresConfirmation()
                ->action(function (CreditNote $record): void {
                    $sent = app(InvoiceService::class)->sendCreditNoteEmail($record);
                    Notification::make()
                        ->title($sent ? 'Credit Note Emailed' : 'Email Delivery Failed')
                        ->body($sent ? 'Credit Note PDF sent to buyer.' : 'Buyer email missing or SMTP not configured.')
                        ->{$sent ? 'success' : 'warning'}()
                        ->send();
                }),
        ];
    }
}
