<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\CreditNote;
use App\Services\SimpleInvoicePdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CreditNoteMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly CreditNote $creditNote,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "GST Credit Note {$this->creditNote->credit_note_number} — Henley Botanicals",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.credit-note',
            with: [
                'creditNote' => $this->creditNote->loadMissing(['invoice', 'items']),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdfBytes = app(SimpleInvoicePdfRenderer::class)->renderCreditNote($this->creditNote);
        $safeName = str_replace('/', '-', $this->creditNote->credit_note_number) . '.pdf';

        return [
            Attachment::fromData(fn (): string => $pdfBytes, $safeName)
                ->withMime('application/pdf'),
        ];
    }
}
