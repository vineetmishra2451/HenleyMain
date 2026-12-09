<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Credit Note {{ $creditNote->credit_note_number }} — Henley</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1f1916; }
        .toolbar { position: sticky; top: 0; z-index: 20; display: flex; align-items: center; justify-content: space-between; padding: 12px 20px; background: #18181b; color: #fff; }
        .btn { display: inline-flex; align-items: center; padding: 8px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; border: 1px solid #3f3f46; background: #27272a; color: #fff; text-decoration: none; cursor: pointer; }
        .btn-primary { background: #941F2E; border-color: #941F2E; }
        .page-wrap { padding: 24px 16px; display: flex; justify-content: center; }
        .sheet { width: 210mm; background: #fff; border-radius: 10px; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08); overflow: hidden; }
        .hdr { background: #941F2E; color: #fff; padding: 24px 28px; display: flex; justify-content: space-between; align-items: center; }
        .body { padding: 24px 28px; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 12px; }
        th { background: #F5F2EC; text-align: left; padding: 9px 8px; font-size: 10.5px; text-transform: uppercase; border-bottom: 1px solid #DCD5CA; }
        td { padding: 9px 8px; border-bottom: 1px solid #EFECE6; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .page-wrap { padding: 0; }
            .sheet { box-shadow: none; width: 100%; }
            @page { size: A4 portrait; margin: 8mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>GST Credit Note {{ $creditNote->credit_note_number }}</strong>
            <span style="font-size: 12px; color: #a1a1aa; margin-left: 8px;">Against Invoice {{ $creditNote->invoice?->invoice_number }}</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ $pdfUrl }}" class="btn">Download PDF</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Credit Note</button>
        </div>
    </div>

    <div class="page-wrap">
        <div class="sheet">
            <div class="hdr">
                <div>
                    <div style="font-size: 18px; font-weight: 800; letter-spacing: 0.18em;">HENLEY</div>
                    <div style="font-size: 12px; opacity: 0.85;">{{ $creditNote->invoice?->seller_name }}</div>
                </div>
                <div style="text-align: right;">
                    <h1 style="margin: 0; font-size: 20px;">GST CREDIT NOTE</h1>
                    <div class="mono" style="font-size: 12px; margin-top: 4px;">{{ $creditNote->credit_note_number }}</div>
                </div>
            </div>

            <div class="body">
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; padding: 12px; background: #FBF9F6; border: 1px solid #E5DFD6; border-radius: 8px; font-size: 12px;">
                    <div><div style="font-size: 10px; color: #6E635B;">CREDIT NOTE #</div><strong class="mono">{{ $creditNote->credit_note_number }}</strong></div>
                    <div><div style="font-size: 10px; color: #6E635B;">ISSUE DATE</div><strong>{{ $creditNote->issued_at?->format('d M Y') }}</strong></div>
                    <div><div style="font-size: 10px; color: #6E635B;">ORIGINAL INVOICE</div><strong class="mono">{{ $creditNote->invoice?->invoice_number }}</strong></div>
                    <div><div style="font-size: 10px; color: #6E635B;">REASON</div><strong>{{ $creditNote->reason->label() }}</strong></div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-top: 16px; font-size: 12.5px;">
                    <div style="border: 1px solid #E5DFD6; border-radius: 8px; padding: 12px;">
                        <div style="font-size: 10px; font-weight: 700; color: #941F2E; text-transform: uppercase;">Seller</div>
                        <strong>{{ $creditNote->invoice?->seller_name }}</strong><br />
                        GSTIN: <span class="mono">{{ $creditNote->invoice?->seller_gstin ?: '—' }}</span><br />
                        {{ $creditNote->invoice?->seller_address }}
                    </div>
                    <div style="border: 1px solid #E5DFD6; border-radius: 8px; padding: 12px;">
                        <div style="font-size: 10px; font-weight: 700; color: #941F2E; text-transform: uppercase;">Buyer</div>
                        <strong>{{ $creditNote->invoice?->buyer_business_name ?: $creditNote->invoice?->buyer_name }}</strong><br />
                        GSTIN: <span class="mono">{{ $creditNote->invoice?->buyer_gstin ?: 'Unregistered (B2C)' }}</span><br />
                        Place of Supply: {{ $creditNote->invoice?->place_of_supply }}
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Credited Item</th>
                            <th>HSN</th>
                            <th class="num">Qty</th>
                            <th class="num">Taxable (₹)</th>
                            <th class="num">GST %</th>
                            <th class="num">Tax Credit (₹)</th>
                            <th class="num">Total Credit (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($creditNote->items as $idx => $item)
                            @php $tax = (float) $item->cgst_amount + (float) $item->sgst_amount + (float) $item->igst_amount; @endphp
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td><strong>{{ $item->description }}</strong></td>
                                <td class="mono">{{ $item->hsn_code }}</td>
                                <td class="num">{{ $item->quantity }}</td>
                                <td class="num">{{ number_format((float) $item->taxable_value, 2) }}</td>
                                <td class="num">{{ number_format((float) $item->gst_rate, 1) }}%</td>
                                <td class="num">{{ number_format($tax, 2) }}</td>
                                <td class="num"><strong>{{ number_format((float) $item->line_total, 2) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 20px; margin-top: 20px;">
                    <div style="background: #FBF9F6; border: 1px solid #E5DFD6; border-radius: 8px; padding: 12px; font-size: 12px;">
                        <div style="font-size: 10px; color: #6E635B; text-transform: uppercase;">Amount in Words</div>
                        <strong>{{ $amountInWords }}</strong>
                        @if($creditNote->reason_notes)
                            <div style="margin-top: 8px; color: #6E635B;">Note: {{ $creditNote->reason_notes }}</div>
                        @endif
                    </div>

                    <table style="margin-top: 0;">
                        <tr><td>Taxable Credit</td><td class="num">₹{{ number_format((float) $creditNote->taxable_amount, 2) }}</td></tr>
                        @if((float) $creditNote->igst_amount > 0)
                            <tr><td>IGST Credit</td><td class="num">₹{{ number_format((float) $creditNote->igst_amount, 2) }}</td></tr>
                        @else
                            <tr><td>CGST Credit</td><td class="num">₹{{ number_format((float) $creditNote->cgst_amount, 2) }}</td></tr>
                            <tr><td>SGST Credit</td><td class="num">₹{{ number_format((float) $creditNote->sgst_amount, 2) }}</td></tr>
                        @endif
                        <tr style="background: #941F2E; color: #fff; font-weight: 700;">
                            <td>Total Credit Value</td>
                            <td class="num">₹{{ number_format((float) $creditNote->total_amount, 2) }}</td>
                        </tr>
                    </table>
                </div>

                <div style="margin-top: 28px; padding-top: 12px; border-top: 1px solid #E5DFD6; display: flex; justify-content: space-between; font-size: 11px; color: #6E635B;">
                    <span>Issued under Section 34 of the CGST Act, 2017.</span>
                    <strong>{{ $signatoryName }}</strong>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
