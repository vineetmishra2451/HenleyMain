<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceType;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GstReportExportService
{
    public function streamInvoicesCsv(?string $financialYear = null, ?string $type = null): StreamedResponse
    {
        $invoices = $this->queryInvoices($financialYear, $type);
        $suffix = $financialYear ? str_replace('/', '-', $financialYear) : 'all-fy';
        $filename = "henley-gst-sales-{$suffix}.csv";

        return response()->streamDownload(function () use ($invoices): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Invoice Number',
                'Invoice Date',
                'Financial Year',
                'Invoice Type',
                'Status',
                'Order Number',
                'Seller Name',
                'Seller GSTIN',
                'Buyer Name',
                'Buyer Business Name',
                'Buyer GSTIN',
                'Place of Supply',
                'Supply Type',
                'Taxable Value (INR)',
                'Discount (INR)',
                'CGST (INR)',
                'SGST (INR)',
                'IGST (INR)',
                'Total Tax (INR)',
                'Shipping (INR)',
                'Grand Total (INR)',
            ]);

            foreach ($invoices as $inv) {
                fputcsv($out, [
                    $inv->invoice_number,
                    optional($inv->issued_at)->format('Y-m-d') ?? '',
                    $inv->financial_year,
                    strtoupper($inv->invoice_type->value),
                    $inv->status->label(),
                    $inv->order?->order_number ?? 'Manual',
                    $inv->seller_name,
                    $inv->seller_gstin ?? '',
                    $inv->buyer_name,
                    $inv->buyer_business_name ?? '',
                    $inv->buyer_gstin ?? '',
                    $inv->place_of_supply,
                    $inv->is_interstate ? 'Inter-State (IGST)' : 'Intra-State (CGST+SGST)',
                    number_format((float) $inv->taxable_amount, 2, '.', ''),
                    number_format((float) $inv->discount_amount, 2, '.', ''),
                    number_format((float) $inv->cgst_amount, 2, '.', ''),
                    number_format((float) $inv->sgst_amount, 2, '.', ''),
                    number_format((float) $inv->igst_amount, 2, '.', ''),
                    number_format((float) $inv->total_tax_amount, 2, '.', ''),
                    number_format((float) $inv->shipping_amount, 2, '.', ''),
                    number_format((float) $inv->grand_total, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function streamCreditNotesCsv(?string $financialYear = null): StreamedResponse
    {
        $notes = $this->queryCreditNotes($financialYear);
        $suffix = $financialYear ? str_replace('/', '-', $financialYear) : 'all-fy';
        $filename = "henley-gst-credit-notes-{$suffix}.csv";

        return response()->streamDownload(function () use ($notes): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Credit Note Number',
                'Credit Note Date',
                'Financial Year',
                'Original Invoice Number',
                'Original Invoice Date',
                'Invoice Type',
                'Reason',
                'Reason Notes',
                'Seller Name',
                'Buyer Name',
                'Buyer GSTIN',
                'Place of Supply',
                'Taxable Credit (INR)',
                'CGST Credit (INR)',
                'SGST Credit (INR)',
                'IGST Credit (INR)',
                'Total Tax Credit (INR)',
                'Total Credited (INR)',
            ]);

            foreach ($notes as $cn) {
                $inv = $cn->invoice;
                fputcsv($out, [
                    $cn->credit_note_number,
                    optional($cn->issued_at)->format('Y-m-d') ?? '',
                    $cn->financial_year,
                    $inv?->invoice_number ?? '',
                    optional($inv?->issued_at)->format('Y-m-d') ?? '',
                    $inv ? strtoupper($inv->invoice_type->value) : '',
                    $cn->reason->label(),
                    $cn->reason_notes ?? '',
                    $inv?->seller_name ?? '',
                    $inv?->buyer_business_name ?: ($inv?->buyer_name ?? ''),
                    $inv?->buyer_gstin ?? '',
                    $inv?->place_of_supply ?? '',
                    number_format((float) $cn->taxable_amount, 2, '.', ''),
                    number_format((float) $cn->cgst_amount, 2, '.', ''),
                    number_format((float) $cn->sgst_amount, 2, '.', ''),
                    number_format((float) $cn->igst_amount, 2, '.', ''),
                    number_format((float) $cn->total_tax_amount, 2, '.', ''),
                    number_format((float) $cn->total_amount, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Multi-sheet Excel Workbook (.xls SpreadsheetML XML) containing GSTR-1 ready worksheets:
     * 1. All Invoices
     * 2. GSTR-1 B2B
     * 3. GSTR-1 B2C
     * 4. HSN Summary
     * 5. Credit Notes
     * 6. Vendor-Wise Summary
     */
    public function streamGstr1Excel(?string $financialYear = null): StreamedResponse
    {
        $invoices = $this->queryInvoices($financialYear);
        $creditNotes = $this->queryCreditNotes($financialYear);
        $b2b = $invoices->filter(fn (Invoice $i): bool => $i->invoice_type === InvoiceType::B2B);
        $b2c = $invoices->filter(fn (Invoice $i): bool => $i->invoice_type === InvoiceType::B2C);

        $hsnRows = $this->buildHsnSummary($invoices);
        $vendorRows = $this->buildVendorSummary($invoices, $creditNotes);

        $suffix = $financialYear ? str_replace('/', '-', $financialYear) : 'all-fy';
        $filename = "henley-gstr1-report-{$suffix}.xls";

        $xml = $this->buildSpreadsheetMl([
            'All Invoices' => [
                'headers' => ['Invoice No', 'Date', 'FY', 'Type', 'Status', 'Order No', 'Seller', 'Seller GSTIN', 'Buyer', 'Buyer GSTIN', 'Place of Supply', 'Taxable (INR)', 'CGST', 'SGST', 'IGST', 'Total Tax', 'Shipping', 'Grand Total'],
                'rows' => $invoices->map(fn (Invoice $i): array => [
                    $i->invoice_number,
                    optional($i->issued_at)->format('Y-m-d') ?? '',
                    $i->financial_year,
                    strtoupper($i->invoice_type->value),
                    $i->status->label(),
                    $i->order?->order_number ?? 'Manual',
                    $i->seller_name,
                    $i->seller_gstin ?? '',
                    $i->buyer_business_name ?: $i->buyer_name,
                    $i->buyer_gstin ?? '',
                    $i->place_of_supply,
                    (float) $i->taxable_amount,
                    (float) $i->cgst_amount,
                    (float) $i->sgst_amount,
                    (float) $i->igst_amount,
                    (float) $i->total_tax_amount,
                    (float) $i->shipping_amount,
                    (float) $i->grand_total,
                ])->values()->all(),
            ],
            'GSTR-1 B2B' => [
                'headers' => ['GSTIN of Recipient', 'Receiver Name', 'Invoice Number', 'Invoice Date', 'Invoice Value', 'Place of Supply', 'Supply Type', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total Tax'],
                'rows' => $b2b->map(fn (Invoice $i): array => [
                    $i->buyer_gstin ?? '',
                    $i->buyer_business_name ?: $i->buyer_name,
                    $i->invoice_number,
                    optional($i->issued_at)->format('d-M-Y') ?? '',
                    (float) $i->grand_total,
                    $i->place_of_supply,
                    $i->is_interstate ? 'Inter-State' : 'Intra-State',
                    (float) $i->taxable_amount,
                    (float) $i->cgst_amount,
                    (float) $i->sgst_amount,
                    (float) $i->igst_amount,
                    (float) $i->total_tax_amount,
                ])->values()->all(),
            ],
            'GSTR-1 B2C' => [
                'headers' => ['Invoice Number', 'Invoice Date', 'Customer Name', 'Place of Supply', 'Supply Type', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total Tax', 'Grand Total'],
                'rows' => $b2c->map(fn (Invoice $i): array => [
                    $i->invoice_number,
                    optional($i->issued_at)->format('d-M-Y') ?? '',
                    $i->buyer_name,
                    $i->place_of_supply,
                    $i->is_interstate ? 'Inter-State' : 'Intra-State',
                    (float) $i->taxable_amount,
                    (float) $i->cgst_amount,
                    (float) $i->sgst_amount,
                    (float) $i->igst_amount,
                    (float) $i->total_tax_amount,
                    (float) $i->grand_total,
                ])->values()->all(),
            ],
            'HSN Summary' => [
                'headers' => ['HSN Code', 'GST Rate (%)', 'Total Quantity', 'Taxable Value (INR)', 'CGST (INR)', 'SGST (INR)', 'IGST (INR)', 'Total Tax (INR)', 'Total Value (INR)'],
                'rows' => $hsnRows,
            ],
            'Credit Notes' => [
                'headers' => ['Credit Note No', 'Date', 'Original Invoice', 'Reason', 'Buyer', 'Buyer GSTIN', 'Taxable Credit', 'CGST Credit', 'SGST Credit', 'IGST Credit', 'Total Credited'],
                'rows' => $creditNotes->map(fn (CreditNote $cn): array => [
                    $cn->credit_note_number,
                    optional($cn->issued_at)->format('Y-m-d') ?? '',
                    $cn->invoice?->invoice_number ?? '',
                    $cn->reason->label(),
                    $cn->invoice?->buyer_business_name ?: ($cn->invoice?->buyer_name ?? ''),
                    $cn->invoice?->buyer_gstin ?? '',
                    (float) $cn->taxable_amount,
                    (float) $cn->cgst_amount,
                    (float) $cn->sgst_amount,
                    (float) $cn->igst_amount,
                    (float) $cn->total_amount,
                ])->values()->all(),
            ],
            'Vendor-Wise Summary' => [
                'headers' => ['Seller / Vendor', 'Seller GSTIN', 'Invoices Count', 'Gross Taxable (INR)', 'CGST (INR)', 'SGST (INR)', 'IGST (INR)', 'Gross Invoiced (INR)', 'Credit Notes (INR)', 'Net Sales (INR)'],
                'rows' => $vendorRows,
            ],
        ]);

        return response()->streamDownload(static function () use ($xml): void {
            echo $xml;
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    private function queryInvoices(?string $financialYear = null, ?string $type = null): Collection
    {
        return Invoice::with(['items', 'order', 'vendor'])
            ->when(filled($financialYear), fn ($q) => $q->where('financial_year', $financialYear))
            ->when(filled($type), fn ($q) => $q->where('invoice_type', $type))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, CreditNote>
     */
    private function queryCreditNotes(?string $financialYear = null): Collection
    {
        return CreditNote::with(['invoice', 'items'])
            ->when(filled($financialYear), fn ($q) => $q->where('financial_year', $financialYear))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return array<int, array<int, string|int|float>>
     */
    private function buildHsnSummary(Collection $invoices): array
    {
        /** @var array<string, array<string, mixed>> $buckets */
        $buckets = [];

        foreach ($invoices as $inv) {
            /** @var InvoiceItem $item */
            foreach ($inv->items as $item) {
                $hsn = $item->hsn_code ?: '0902';
                $rate = number_format((float) $item->gst_rate, 2, '.', '');
                $key = "{$hsn}|{$rate}";

                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'hsn' => $hsn,
                        'rate' => (float) $item->gst_rate,
                        'qty' => 0,
                        'taxable' => 0.0,
                        'cgst' => 0.0,
                        'sgst' => 0.0,
                        'igst' => 0.0,
                        'total' => 0.0,
                    ];
                }

                $buckets[$key]['qty'] += (int) $item->quantity;
                $buckets[$key]['taxable'] = round($buckets[$key]['taxable'] + (float) $item->taxable_value, 2);
                $buckets[$key]['cgst'] = round($buckets[$key]['cgst'] + (float) $item->cgst_amount, 2);
                $buckets[$key]['sgst'] = round($buckets[$key]['sgst'] + (float) $item->sgst_amount, 2);
                $buckets[$key]['igst'] = round($buckets[$key]['igst'] + (float) $item->igst_amount, 2);
                $buckets[$key]['total'] = round($buckets[$key]['total'] + (float) $item->line_total, 2);
            }
        }

        ksort($buckets);

        return array_values(array_map(static fn (array $b): array => [
            (string) $b['hsn'],
            (float) $b['rate'],
            (int) $b['qty'],
            (float) $b['taxable'],
            (float) $b['cgst'],
            (float) $b['sgst'],
            (float) $b['igst'],
            round((float) $b['cgst'] + (float) $b['sgst'] + (float) $b['igst'], 2),
            (float) $b['total'],
        ], $buckets));
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditNote>  $creditNotes
     * @return array<int, array<int, string|int|float>>
     */
    private function buildVendorSummary(Collection $invoices, Collection $creditNotes): array
    {
        $creditsBySeller = [];
        foreach ($creditNotes as $cn) {
            $key = $cn->vendor_id ? "vendor:{$cn->vendor_id}" : 'company';
            $creditsBySeller[$key] = round(($creditsBySeller[$key] ?? 0.0) + (float) $cn->total_amount, 2);
        }

        $grouped = $invoices->groupBy(fn (Invoice $i): string => $i->vendor_id ? "vendor:{$i->vendor_id}" : 'company');
        $rows = [];

        foreach ($grouped as $key => $group) {
            /** @var Invoice $first */
            $first = $group->first();
            $gross = round((float) $group->sum('grand_total'), 2);
            $credited = $creditsBySeller[$key] ?? 0.0;

            $rows[] = [
                $first->seller_name,
                $first->seller_gstin ?? '',
                $group->count(),
                round((float) $group->sum('taxable_amount'), 2),
                round((float) $group->sum('cgst_amount'), 2),
                round((float) $group->sum('sgst_amount'), 2),
                round((float) $group->sum('igst_amount'), 2),
                $gross,
                $credited,
                round(max(0.0, $gross - $credited), 2),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, array{headers: array<int, string>, rows: array<int, array<int, string|int|float>>}>  $sheets
     */
    private function buildSpreadsheetMl(array $sheets): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<?mso-application progid=\"Excel.Sheet\"?>\n";
        $xml .= "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\"\n";
        $xml .= " xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n";
        $xml .= " <Styles>\n";
        $xml .= "  <Style ss:ID=\"Header\">\n";
        $xml .= "   <Font ss:Bold=\"1\" ss:Color=\"#FFFFFF\"/>\n";
        $xml .= "   <Interior ss:Color=\"#4B1421\" ss:Pattern=\"Solid\"/>\n";
        $xml .= "  </Style>\n";
        $xml .= "  <Style ss:ID=\"Num\">\n";
        $xml .= "   <NumberFormat ss:Format=\"0.00\"/>\n";
        $xml .= "  </Style>\n";
        $xml .= " </Styles>\n";

        foreach ($sheets as $name => $sheet) {
            $safeName = htmlspecialchars(substr($name, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= " <Worksheet ss:Name=\"{$safeName}\">\n  <Table>\n";

            // Header row
            $xml .= "   <Row>\n";
            foreach ($sheet['headers'] as $header) {
                $val = htmlspecialchars((string) $header, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= "    <Cell ss:StyleID=\"Header\"><Data ss:Type=\"String\">{$val}</Data></Cell>\n";
            }
            $xml .= "   </Row>\n";

            // Data rows
            foreach ($sheet['rows'] as $row) {
                $xml .= "   <Row>\n";
                foreach ($row as $cell) {
                    if (is_int($cell) || is_float($cell)) {
                        $style = is_float($cell) ? ' ss:StyleID="Num"' : '';
                        $xml .= "    <Cell{$style}><Data ss:Type=\"Number\">{$cell}</Data></Cell>\n";
                    } else {
                        $val = htmlspecialchars((string) $cell, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                        $xml .= "    <Cell><Data ss:Type=\"String\">{$val}</Data></Cell>\n";
                    }
                }
                $xml .= "   </Row>\n";
            }

            $xml .= "  </Table>\n </Worksheet>\n";
        }

        $xml .= "</Workbook>\n";

        return $xml;
    }
}
