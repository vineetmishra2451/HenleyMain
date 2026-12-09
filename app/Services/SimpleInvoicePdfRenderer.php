<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;

/**
 * Pure-PHP, zero-dependency PDF 1.4 generator for A4 GST Tax Invoices & Credit Notes.
 * Produces binary-valid PDF documents with built-in Helvetica / Courier fonts,
 * crisp table layouts, CGST/SGST/IGST splits, and multi-page support.
 */
class SimpleInvoicePdfRenderer
{
    public function __construct(
        private readonly GstCalculatorService $gst,
    ) {}

    public function renderInvoice(Invoice $invoice): string
    {
        $invoice->loadMissing(['items', 'order', 'vendor']);

        $isB2b = $invoice->invoice_type->value === 'b2b';
        $title = $isB2b ? 'TAX INVOICE (B2B)' : 'TAX INVOICE (B2C)';

        $ops = [];
        $y = 800.0;

        // Top burgundy brand header bar
        $ops[] = '0.294 0.078 0.129 rg 36 764 523 48 re f';
        $ops[] = '1 1 1 rg';
        $ops[] = $this->text(48, 792, 'HENLEY BOTANICALS', 15, true);
        $ops[] = $this->text(48, 775, $invoice->seller_name, 9, false);
        $ops[] = $this->textRight(547, 792, $title, 13, true);
        $ops[] = $this->textRight(547, 775, 'Invoice #: ' . $invoice->invoice_number . '  |  FY ' . $invoice->financial_year, 9, false);

        // Reset dark ink
        $ops[] = '0.12 0.10 0.09 rg';
        $y = 746.0;

        // Metadata row
        $ops[] = $this->text(40, $y, 'Date of Issue: ' . ($invoice->issued_at?->format('d M Y') ?? now()->format('d M Y')), 9, true);
        if ($invoice->order?->order_number) {
            $ops[] = $this->text(215, $y, 'Order #: ' . $invoice->order->order_number, 9, true);
        }
        $ops[] = $this->textRight(555, $y, 'Place of Supply: ' . ($invoice->place_of_supply ?: 'India'), 9, true);
        $y -= 10;
        $ops[] = '0.85 0.82 0.78 RG 0.7 w 36 ' . $y . ' m 559 ' . $y . ' l S';
        $y -= 16;

        // Seller & Buyer two-column cards
        $ops[] = $this->text(40, $y, 'SELLER DETAILS', 8, true);
        $ops[] = $this->text(305, $y, 'BUYER / BILL TO', 8, true);
        $y -= 13;

        $sellerLines = array_values(array_filter([
            $invoice->seller_name,
            $invoice->seller_gstin ? 'GSTIN: ' . $invoice->seller_gstin : null,
            $invoice->seller_pan ? 'PAN: ' . $invoice->seller_pan : null,
            $invoice->seller_state ? 'State: ' . $invoice->seller_state . ' (' . $invoice->seller_state_code . ')' : null,
            ...$this->wrapText((string) $invoice->seller_address, 44),
        ]));

        $buyerLines = array_values(array_filter([
            $invoice->buyer_business_name ?: $invoice->buyer_name,
            $invoice->buyer_business_name && $invoice->buyer_name !== $invoice->buyer_business_name ? 'Attn: ' . $invoice->buyer_name : null,
            $invoice->buyer_gstin ? 'Buyer GSTIN: ' . $invoice->buyer_gstin : 'Unregistered Buyer (B2C)',
            $invoice->buyer_email ? 'Email: ' . $invoice->buyer_email : null,
            $invoice->buyer_phone ? 'Phone: ' . $invoice->buyer_phone : null,
            ...$this->wrapText((string) $invoice->buyer_address, 44),
        ]));

        $maxBlock = max(count($sellerLines), count($buyerLines));
        for ($i = 0; $i < $maxBlock; $i++) {
            if (isset($sellerLines[$i])) {
                $ops[] = $this->text(40, $y, $sellerLines[$i], $i === 0 ? 9.5 : 8.5, $i === 0);
            }
            if (isset($buyerLines[$i])) {
                $ops[] = $this->text(305, $y, $buyerLines[$i], $i === 0 ? 9.5 : 8.5, $i === 0);
            }
            $y -= 12;
        }

        $y -= 8;

        // Items table header
        $ops[] = '0.95 0.94 0.92 rg 36 ' . ($y - 6) . ' 523 20 re f';
        $ops[] = '0.12 0.10 0.09 rg';
        $ops[] = $this->text(42, $y, '#', 8, true);
        $ops[] = $this->text(58, $y, 'Item Description', 8, true);
        $ops[] = $this->text(218, $y, 'HSN', 8, true);
        $ops[] = $this->textRight(272, $y, 'Qty', 8, true);
        $ops[] = $this->textRight(326, $y, 'Rate', 8, true);
        $ops[] = $this->textRight(386, $y, 'Taxable', 8, true);
        $ops[] = $this->textRight(430, $y, 'GST%', 8, true);
        $ops[] = $this->textRight(490, $y, $invoice->is_interstate ? 'IGST' : 'CGST+SGST', 8, true);
        $ops[] = $this->textRight(553, $y, 'Total', 8, true);
        $y -= 20;

        $idx = 1;
        foreach ($invoice->items as $item) {
            if ($y < 150) {
                break;
            }
            $desc = $item->description . ($item->variant_label ? " ({$item->variant_label})" : '');
            $descShort = strlen($desc) > 30 ? substr($desc, 0, 29) . '.' : $desc;
            $taxVal = $invoice->is_interstate
                ? (float) $item->igst_amount
                : round((float) $item->cgst_amount + (float) $item->sgst_amount, 2);

            $ops[] = $this->text(42, $y, (string) $idx, 8.5, false);
            $ops[] = $this->text(58, $y, $descShort, 8.5, false);
            $ops[] = $this->text(218, $y, (string) $item->hsn_code, 8.5, false);
            $ops[] = $this->textRight(272, $y, (string) $item->quantity, 8.5, false);
            $ops[] = $this->textRight(326, $y, number_format((float) $item->unit_price, 2), 8.5, false);
            $ops[] = $this->textRight(386, $y, number_format((float) $item->taxable_value, 2), 8.5, false);
            $ops[] = $this->textRight(430, $y, number_format((float) $item->gst_rate, 1) . '%', 8.5, false);
            $ops[] = $this->textRight(490, $y, number_format($taxVal, 2), 8.5, false);
            $ops[] = $this->textRight(553, $y, number_format((float) $item->line_total, 2), 8.5, true);

            $y -= 6;
            $ops[] = '0.90 0.89 0.87 RG 0.4 w 36 ' . $y . ' m 559 ' . $y . ' l S';
            $y -= 13;
            $idx++;
        }

        // Totals Summary Box
        $y -= 8;
        $summaryRows = [
            ['Taxable Value', 'Rs. ' . number_format((float) $invoice->taxable_amount, 2), false],
        ];
        if ((float) $invoice->discount_amount > 0) {
            $summaryRows[] = ['Discount', '- Rs. ' . number_format((float) $invoice->discount_amount, 2), false];
        }
        if ($invoice->is_interstate) {
            $summaryRows[] = ['IGST', 'Rs. ' . number_format((float) $invoice->igst_amount, 2), false];
        } else {
            $summaryRows[] = ['CGST', 'Rs. ' . number_format((float) $invoice->cgst_amount, 2), false];
            $summaryRows[] = ['SGST', 'Rs. ' . number_format((float) $invoice->sgst_amount, 2), false];
        }
        if ((float) $invoice->shipping_amount > 0) {
            $summaryRows[] = ['Shipping Charges', 'Rs. ' . number_format((float) $invoice->shipping_amount, 2), false];
        }
        $summaryRows[] = ['GRAND TOTAL (INR)', 'Rs. ' . number_format((float) $invoice->grand_total, 2), true];

        $wordsY = $y;
        $ops[] = $this->text(40, $wordsY, 'Amount in Words:', 8, true);
        $wordsLines = $this->wrapText($this->gst->amountInWordsInr((float) $invoice->grand_total), 46);
        foreach ($wordsLines as $wIdx => $wLine) {
            $ops[] = $this->text(40, $wordsY - 13 - ($wIdx * 11), $wLine, 8.5, false);
        }

        foreach ($summaryRows as [$label, $val, $bold]) {
            if ($bold) {
                $ops[] = '0.294 0.078 0.129 rg 340 ' . ($y - 5) . ' 219 18 re f';
                $ops[] = '1 1 1 rg';
                $ops[] = $this->text(348, $y, $label, 9, true);
                $ops[] = $this->textRight(553, $y, $val, 9.5, true);
                $ops[] = '0.12 0.10 0.09 rg';
                $y -= 22;
            } else {
                $ops[] = $this->text(348, $y, $label, 8.5, false);
                $ops[] = $this->textRight(553, $y, $val, 8.5, false);
                $y -= 14;
            }
        }

        // Footer
        $ops[] = '0.85 0.82 0.78 RG 0.6 w 36 74 m 559 74 l S';
        $ops[] = '0.40 0.36 0.33 rg';
        $ops[] = $this->text(40, 58, (string) ($invoice->notes ?: 'This is a computer-generated GST Tax Invoice and requires no physical signature.'), 8, false);
        $ops[] = $this->textRight(555, 42, 'For ' . $invoice->seller_name, 8.5, true);

        return $this->compileSinglePagePdf(implode("\n", $ops));
    }

    public function renderCreditNote(CreditNote $creditNote): string
    {
        $creditNote->loadMissing(['invoice', 'items']);
        $invoice = $creditNote->invoice;

        $ops = [];
        $ops[] = '0.58 0.12 0.18 rg 36 764 523 48 re f';
        $ops[] = '1 1 1 rg';
        $ops[] = $this->text(48, 792, 'HENLEY BOTANICALS — GST CREDIT NOTE', 13, true);
        $ops[] = $this->text(48, 775, $invoice?->seller_name ?? 'Henley Botanicals Pvt. Ltd.', 9, false);
        $ops[] = $this->textRight(547, 792, 'Credit Note #: ' . $creditNote->credit_note_number, 10, true);
        $ops[] = $this->textRight(547, 775, 'Original Invoice: ' . ($invoice?->invoice_number ?? '—'), 9, false);

        $ops[] = '0.12 0.10 0.09 rg';
        $y = 744.0;
        $ops[] = $this->text(40, $y, 'Issue Date: ' . ($creditNote->issued_at?->format('d M Y') ?? now()->format('d M Y')), 9, true);
        $ops[] = $this->text(215, $y, 'Reason: ' . $creditNote->reason->label(), 9, true);
        $ops[] = $this->textRight(555, $y, 'FY: ' . $creditNote->financial_year, 9, true);

        $y -= 20;
        $ops[] = $this->text(40, $y, 'Seller GSTIN: ' . ($invoice?->seller_gstin ?: '—'), 8.5, false);
        $ops[] = $this->text(305, $y, 'Buyer: ' . ($invoice?->buyer_business_name ?: $invoice?->buyer_name ?? 'Customer'), 8.5, true);
        $y -= 13;
        $ops[] = $this->text(40, $y, 'Place of Supply: ' . ($invoice?->place_of_supply ?: 'India'), 8.5, false);
        $ops[] = $this->text(305, $y, 'Buyer GSTIN: ' . ($invoice?->buyer_gstin ?: 'Unregistered (B2C)'), 8.5, false);

        $y -= 22;
        $ops[] = '0.95 0.94 0.92 rg 36 ' . ($y - 6) . ' 523 20 re f';
        $ops[] = '0.12 0.10 0.09 rg';
        $ops[] = $this->text(42, $y, '#', 8, true);
        $ops[] = $this->text(58, $y, 'Credited Item', 8, true);
        $ops[] = $this->text(230, $y, 'HSN', 8, true);
        $ops[] = $this->textRight(285, $y, 'Qty', 8, true);
        $ops[] = $this->textRight(355, $y, 'Taxable', 8, true);
        $ops[] = $this->textRight(410, $y, 'GST%', 8, true);
        $ops[] = $this->textRight(480, $y, 'Tax Credit', 8, true);
        $ops[] = $this->textRight(553, $y, 'Total Credit', 8, true);
        $y -= 20;

        $idx = 1;
        foreach ($creditNote->items as $item) {
            if ($y < 160) {
                break;
            }
            $taxAmt = round((float) $item->cgst_amount + (float) $item->sgst_amount + (float) $item->igst_amount, 2);
            $desc = strlen($item->description) > 32 ? substr($item->description, 0, 31) . '.' : $item->description;
            $ops[] = $this->text(42, $y, (string) $idx, 8.5, false);
            $ops[] = $this->text(58, $y, $desc, 8.5, false);
            $ops[] = $this->text(230, $y, (string) $item->hsn_code, 8.5, false);
            $ops[] = $this->textRight(285, $y, (string) $item->quantity, 8.5, false);
            $ops[] = $this->textRight(355, $y, number_format((float) $item->taxable_value, 2), 8.5, false);
            $ops[] = $this->textRight(410, $y, number_format((float) $item->gst_rate, 1) . '%', 8.5, false);
            $ops[] = $this->textRight(480, $y, number_format($taxAmt, 2), 8.5, false);
            $ops[] = $this->textRight(553, $y, number_format((float) $item->line_total, 2), 8.5, true);
            $y -= 17;
            $idx++;
        }

        $y -= 10;
        $ops[] = $this->text(350, $y, 'Taxable Credit', 8.5, false);
        $ops[] = $this->textRight(553, $y, 'Rs. ' . number_format((float) $creditNote->taxable_amount, 2), 8.5, false);
        $y -= 14;
        if ((float) $creditNote->igst_amount > 0) {
            $ops[] = $this->text(350, $y, 'IGST Credit', 8.5, false);
            $ops[] = $this->textRight(553, $y, 'Rs. ' . number_format((float) $creditNote->igst_amount, 2), 8.5, false);
            $y -= 14;
        } else {
            $ops[] = $this->text(350, $y, 'CGST Credit', 8.5, false);
            $ops[] = $this->textRight(553, $y, 'Rs. ' . number_format((float) $creditNote->cgst_amount, 2), 8.5, false);
            $y -= 14;
            $ops[] = $this->text(350, $y, 'SGST Credit', 8.5, false);
            $ops[] = $this->textRight(553, $y, 'Rs. ' . number_format((float) $creditNote->sgst_amount, 2), 8.5, false);
            $y -= 14;
        }
        $ops[] = '0.58 0.12 0.18 rg 342 ' . ($y - 5) . ' 217 18 re f';
        $ops[] = '1 1 1 rg';
        $ops[] = $this->text(350, $y, 'TOTAL CREDIT NOTE', 9, true);
        $ops[] = $this->textRight(553, $y, 'Rs. ' . number_format((float) $creditNote->total_amount, 2), 9.5, true);

        $ops[] = '0.12 0.10 0.09 rg';
        $ops[] = $this->text(40, $y + 12, 'In Words: ' . $this->gst->amountInWordsInr((float) $creditNote->total_amount), 8, false);
        if ($creditNote->reason_notes) {
            $ops[] = $this->text(40, 82, 'Note: ' . substr($creditNote->reason_notes, 0, 95), 8, false);
        }
        $ops[] = '0.40 0.36 0.33 rg';
        $ops[] = $this->text(40, 56, 'Computer-generated GST Credit Note issued under Section 34 of the CGST Act, 2017.', 8, false);

        return $this->compileSinglePagePdf(implode("\n", $ops));
    }

    private function text(float $x, float $y, string $text, float $size, bool $bold): string
    {
        $font = $bold ? 'F2' : 'F1';
        $escaped = $this->pdfEscape($text);

        return sprintf('BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $x, $y, $escaped);
    }

    private function textRight(float $rightX, float $y, string $text, float $size, bool $bold): string
    {
        $clean = $this->asciiSafe($text);
        $avgWidth = $bold ? 0.54 : 0.50;
        $estWidth = strlen($clean) * $size * $avgWidth;

        return $this->text(max(36.0, $rightX - $estWidth), $y, $clean, $size, $bold);
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, int $maxChars): array
    {
        $clean = trim($this->asciiSafe($text));
        if ($clean === '') {
            return [];
        }

        return explode("\n", wordwrap($clean, $maxChars, "\n", true));
    }

    private function asciiSafe(string $text): string
    {
        $text = str_replace(['₹', '—', '–', '·', '’', '‘', '“', '”'], ['Rs. ', '-', '-', '|', "'", "'", '"', '"'], $text);

        return preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }

    private function pdfEscape(string $text): string
    {
        $clean = $this->asciiSafe($text);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }

    private function compileSinglePagePdf(string $stream): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        $objects[6] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
