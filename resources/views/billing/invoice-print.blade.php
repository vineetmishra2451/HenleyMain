<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Tax Invoice {{ $invoice->invoice_number }} — Henley</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f3f4f6;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1f1916;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 20px;
            background: #18181b;
            color: #fff;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #3f3f46;
            background: #27272a;
            color: #fff;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary { background: #4B1421; border-color: #4B1421; }
        .page-wrap { padding: 24px 16px; display: flex; justify-content: center; }
        .invoice-sheet {
            width: 210mm;
            min-height: 270mm;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        .inv-header {
            background: #4B1421;
            color: #fff;
            padding: 24px 28px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
        }
        .brand { font-size: 20px; font-weight: 800; letter-spacing: 0.18em; }
        .sub { font-size: 12px; opacity: 0.85; margin-top: 4px; }
        .inv-title { text-align: right; }
        .inv-title h1 { margin: 0; font-size: 20px; letter-spacing: 0.06em; }
        .pill {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 10px;
            border-radius: 999px;
            background: rgba(230, 198, 135, 0.22);
            border: 1px solid rgba(230, 198, 135, 0.5);
            color: #E6C687;
            font-size: 11px;
            font-weight: 700;
        }
        .body { padding: 24px 28px; }
        .meta-bar {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            padding: 12px 14px;
            background: #FBF9F6;
            border: 1px solid #E5DFD6;
            border-radius: 8px;
            font-size: 12px;
        }
        .meta-bar label { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #6E635B; }
        .meta-bar strong { display: block; margin-top: 2px; font-size: 13px; color: #1f1916; }
        .parties {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 18px;
        }
        .party-box {
            border: 1px solid #E5DFD6;
            border-radius: 8px;
            padding: 14px;
            font-size: 12.5px;
            line-height: 1.5;
        }
        .party-box h3 {
            margin: 0 0 6px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: #4B1421;
        }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 12px; }
        th {
            background: #F5F2EC;
            text-align: left;
            padding: 9px 8px;
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #4b423c;
            border-bottom: 1px solid #DCD5CA;
        }
        td { padding: 9px 8px; border-bottom: 1px solid #EFECE6; vertical-align: top; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .summary-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 24px;
            margin-top: 20px;
            align-items: start;
        }
        .words-box {
            background: #FBF9F6;
            border: 1px solid #E5DFD6;
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 12px;
        }
        .totals-table td { padding: 6px 8px; border-bottom: 1px solid #EFECE6; }
        .grand-row td {
            background: #4B1421;
            color: #fff;
            font-weight: 700;
            font-size: 14px;
            padding: 10px 12px;
        }
        .footer {
            margin-top: 32px;
            padding-top: 14px;
            border-top: 1px solid #E5DFD6;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            font-size: 11px;
            color: #6E635B;
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .page-wrap { padding: 0; }
            .invoice-sheet { box-shadow: none; width: 100%; border-radius: 0; }
            @page { size: A4 portrait; margin: 8mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Tax Invoice {{ $invoice->invoice_number }}</strong>
            <span style="font-size: 12px; color: #a1a1aa; margin-left: 8px;">FY {{ $invoice->financial_year }} · {{ $invoice->invoice_type->label() }}</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ $pdfUrl }}" class="btn">Download PDF</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Invoice</button>
        </div>
    </div>

    <div class="page-wrap">
        <div class="invoice-sheet">
            <div class="inv-header">
                <div>
                    <div class="brand">HENLEY</div>
                    <div class="sub">{{ $invoice->seller_name }}</div>
                </div>
                <div class="inv-title">
                    <h1>TAX INVOICE</h1>
                    <span class="pill">{{ $invoice->invoice_type->label() }}</span>
                </div>
            </div>

            <div class="body">
                <div class="meta-bar">
                    <div>
                        <label>Invoice Number</label>
                        <strong class="mono">{{ $invoice->invoice_number }}</strong>
                    </div>
                    <div>
                        <label>Invoice Date</label>
                        <strong>{{ $invoice->issued_at?->format('d M Y') }}</strong>
                    </div>
                    <div>
                        <label>Order Reference</label>
                        <strong class="mono">{{ $invoice->order?->order_number ?? 'Direct Invoice' }}</strong>
                    </div>
                    <div>
                        <label>Place of Supply</label>
                        <strong>{{ $invoice->place_of_supply ?: 'India' }}</strong>
                    </div>
                </div>

                <div class="parties">
                    <div class="party-box">
                        <h3>Sold By (Seller)</h3>
                        <strong>{{ $invoice->seller_name }}</strong><br />
                        @if($invoice->seller_gstin)
                            GSTIN: <span class="mono">{{ $invoice->seller_gstin }}</span><br />
                        @endif
                        @if($invoice->seller_pan)
                            PAN: <span class="mono">{{ $invoice->seller_pan }}</span><br />
                        @endif
                        State: {{ $invoice->seller_state }} ({{ $invoice->seller_state_code }})<br />
                        {{ $invoice->seller_address }}
                    </div>

                    <div class="party-box">
                        <h3>Billed To (Buyer)</h3>
                        <strong>{{ $invoice->buyer_business_name ?: $invoice->buyer_name }}</strong><br />
                        @if($invoice->buyer_business_name && $invoice->buyer_name !== $invoice->buyer_business_name)
                            Attn: {{ $invoice->buyer_name }}<br />
                        @endif
                        @if($invoice->buyer_gstin)
                            Buyer GSTIN: <span class="mono"><strong>{{ $invoice->buyer_gstin }}</strong></span><br />
                        @else
                            Unregistered Buyer (B2C)<br />
                        @endif
                        @if($invoice->buyer_email) {{ $invoice->buyer_email }}<br /> @endif
                        @if($invoice->buyer_phone) {{ $invoice->buyer_phone }}<br /> @endif
                        {{ $invoice->buyer_address }}
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Item Description</th>
                            <th>HSN</th>
                            <th class="num">Qty</th>
                            <th class="num">Rate (₹)</th>
                            <th class="num">Taxable (₹)</th>
                            <th class="num">GST %</th>
                            @if($invoice->is_interstate)
                                <th class="num">IGST (₹)</th>
                            @else
                                <th class="num">CGST (₹)</th>
                                <th class="num">SGST (₹)</th>
                            @endif
                            <th class="num">Total (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->items as $idx => $item)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <strong>{{ $item->description }}</strong>
                                    @if($item->variant_label)
                                        <div style="font-size: 11px; color: #6E635B;">{{ $item->variant_label }} @if($item->sku) · {{ $item->sku }} @endif</div>
                                    @endif
                                </td>
                                <td class="mono">{{ $item->hsn_code }}</td>
                                <td class="num">{{ $item->quantity }}</td>
                                <td class="num">{{ number_format((float) $item->unit_price, 2) }}</td>
                                <td class="num">{{ number_format((float) $item->taxable_value, 2) }}</td>
                                <td class="num">{{ number_format((float) $item->gst_rate, 1) }}%</td>
                                @if($invoice->is_interstate)
                                    <td class="num">{{ number_format((float) $item->igst_amount, 2) }}</td>
                                @else
                                    <td class="num">{{ number_format((float) $item->cgst_amount, 2) }}</td>
                                    <td class="num">{{ number_format((float) $item->sgst_amount, 2) }}</td>
                                @endif
                                <td class="num"><strong>{{ number_format((float) $item->line_total, 2) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="summary-grid">
                    <div class="words-box">
                        <div style="font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #6E635B;">Amount in Words</div>
                        <strong style="display: block; margin-top: 4px;">{{ $amountInWords }}</strong>
                        <div style="margin-top: 10px; font-size: 11px; color: #6E635B;">
                            Tax Supply Type: <strong>{{ $invoice->is_interstate ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)' }}</strong><br />
                            Status: <strong>{{ $invoice->status->label() }}</strong>
                        </div>
                    </div>

                    <table class="totals-table" style="margin-top: 0;">
                        <tr>
                            <td>Taxable Value</td>
                            <td class="num">₹{{ number_format((float) $invoice->taxable_amount, 2) }}</td>
                        </tr>
                        @if((float) $invoice->discount_amount > 0)
                            <tr>
                                <td>Discount</td>
                                <td class="num">-₹{{ number_format((float) $invoice->discount_amount, 2) }}</td>
                            </tr>
                        @endif
                        @if($invoice->is_interstate)
                            <tr>
                                <td>IGST</td>
                                <td class="num">₹{{ number_format((float) $invoice->igst_amount, 2) }}</td>
                            </tr>
                        @else
                            <tr>
                                <td>CGST</td>
                                <td class="num">₹{{ number_format((float) $invoice->cgst_amount, 2) }}</td>
                            </tr>
                            <tr>
                                <td>SGST</td>
                                <td class="num">₹{{ number_format((float) $invoice->sgst_amount, 2) }}</td>
                            </tr>
                        @endif
                        @if((float) $invoice->shipping_amount > 0)
                            <tr>
                                <td>Shipping Charges</td>
                                <td class="num">₹{{ number_format((float) $invoice->shipping_amount, 2) }}</td>
                            </tr>
                        @endif
                        <tr class="grand-row">
                            <td>Grand Total</td>
                            <td class="num">₹{{ number_format((float) $invoice->grand_total, 2) }}</td>
                        </tr>
                    </table>
                </div>

                <div class="footer">
                    <div style="max-width: 60%;">
                        {{ $invoice->notes }}
                    </div>
                    <div style="text-align: right;">
                        <div style="font-weight: 700; color: #1f1916;">For {{ $invoice->seller_name }}</div>
                        <div style="margin-top: 24px;">{{ $signatoryName }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
