<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use App\Services\GstCalculatorService;
use App\Services\InvoiceService;
use App\Services\SimpleInvoicePdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BillingDocumentController extends Controller
{
    public function __construct(
        private readonly SimpleInvoicePdfRenderer $pdfRenderer,
        private readonly GstCalculatorService $gst,
        private readonly InvoiceService $invoiceService,
    ) {}

    public function printInvoice(Request $request, Invoice $invoice): View
    {
        $user = $this->resolveAuthenticatedUser($request);
        $this->authorizeInvoiceAccess($user, $invoice);

        $invoice->loadMissing(['items', 'order', 'vendor', 'creditNotes']);
        $profile = $this->invoiceService->getCompanyBillingProfile();

        return view('billing.invoice-print', [
            'invoice' => $invoice,
            'amountInWords' => $this->gst->amountInWordsInr((float) $invoice->grand_total),
            'signatoryName' => $profile['signatory_name'],
            'pdfUrl' => $request->query('token')
                ? url("/api/account/invoices/{$invoice->id}/pdf?token=" . urlencode((string) $request->query('token')))
                : route('billing.invoices.pdf', $invoice),
        ]);
    }

    public function downloadInvoicePdf(Request $request, Invoice $invoice): Response
    {
        $user = $this->resolveAuthenticatedUser($request);
        $this->authorizeInvoiceAccess($user, $invoice);

        $pdfBytes = $this->pdfRenderer->renderInvoice($invoice);
        $filename = str_replace('/', '-', $invoice->invoice_number) . '.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function printCreditNote(Request $request, CreditNote $creditNote): View
    {
        $user = $this->resolveAuthenticatedUser($request);
        $this->authorizeCreditNoteAccess($user, $creditNote);

        $creditNote->loadMissing(['invoice', 'items', 'order']);
        $profile = $this->invoiceService->getCompanyBillingProfile();

        return view('billing.credit-note-print', [
            'creditNote' => $creditNote,
            'amountInWords' => $this->gst->amountInWordsInr((float) $creditNote->total_amount),
            'signatoryName' => $profile['signatory_name'],
            'pdfUrl' => $request->query('token')
                ? url("/api/account/credit-notes/{$creditNote->id}/pdf?token=" . urlencode((string) $request->query('token')))
                : route('billing.credit-notes.pdf', $creditNote),
        ]);
    }

    public function downloadCreditNotePdf(Request $request, CreditNote $creditNote): Response
    {
        $user = $this->resolveAuthenticatedUser($request);
        $this->authorizeCreditNoteAccess($user, $creditNote);

        $pdfBytes = $this->pdfRenderer->renderCreditNote($creditNote);
        $filename = str_replace('/', '-', $creditNote->credit_note_number) . '.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    private function resolveAuthenticatedUser(Request $request): ?User
    {
        if ($request->user() instanceof User) {
            return $request->user();
        }

        $token = $request->bearerToken() ?: (string) $request->query('token', '');
        if ($token !== '') {
            return User::findByApiToken($token);
        }

        return null;
    }

    private function authorizeInvoiceAccess(?User $user, Invoice $invoice): void
    {
        if (! $user) {
            abort(401, 'Authentication required to access invoices.');
        }

        if (in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return;
        }

        if ($user->role === UserRole::VENDOR && ! empty($user->vendor_id) && $invoice->vendor_id === $user->vendor_id) {
            return;
        }

        if ($invoice->user_id === $user->id) {
            return;
        }

        if ($invoice->order && $invoice->order->user_id === $user->id) {
            return;
        }

        abort(403, 'You do not have permission to view this invoice.');
    }

    private function authorizeCreditNoteAccess(?User $user, CreditNote $creditNote): void
    {
        if (! $user) {
            abort(401, 'Authentication required to access credit notes.');
        }

        if (in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return;
        }

        if ($user->role === UserRole::VENDOR && ! empty($user->vendor_id) && $creditNote->vendor_id === $user->vendor_id) {
            return;
        }

        if ($creditNote->user_id === $user->id || $creditNote->invoice?->user_id === $user->id) {
            return;
        }

        abort(403, 'You do not have permission to view this credit note.');
    }
}
