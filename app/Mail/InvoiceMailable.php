<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Invoice;
use App\Services\SimpleInvoicePdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Invoice $invoice,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "GST Tax Invoice {$this->invoice->invoice_number} — {$this->invoice->seller_name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoice',
            with: [
                'invoice' => $this->invoice->loadMissing(['items', 'order']),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdfBytes = app(SimpleInvoicePdfRenderer::class)->renderInvoice($this->invoice);
        $safeName = str_replace('/', '-', $this->invoice->invoice_number) . '.pdf';

        return [
            Attachment::fromData(fn (): string => $pdfBytes, $safeName)
                ->withMime('application/pdf'),
        ];
    }
}
