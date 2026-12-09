<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Invoices\Pages;

use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Services\InvoiceService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $lines = $data['lines'] ?? [];
        $sendEmail = (bool) ($data['send_email'] ?? false);

        $invoice = app(InvoiceService::class)->createManualInvoice($data, $lines, $sendEmail);

        Notification::make()
            ->title("GST Invoice {$invoice->invoice_number} Issued")
            ->body('Total: ₹' . number_format((float) $invoice->grand_total, 2) . ' (' . strtoupper($invoice->invoice_type->value) . ')')
            ->success()
            ->send();

        return $invoice;
    }

    protected function getRedirectUrl(): string
    {
        return InvoiceResource::getUrl('view', ['record' => $this->record]);
    }
}
