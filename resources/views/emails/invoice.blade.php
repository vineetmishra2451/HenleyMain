<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>GST Tax Invoice {{ $invoice->invoice_number }}</title>
</head>
<body style="margin:0; padding:24px; background:#FBF9F6; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color:#221A17;">
    <div style="max-width:600px; margin:0 auto; background:#FFFFFF; border:1px solid #E5DFD6; border-radius:12px; overflow:hidden;">
        <div style="background:#4B1421; color:#FFFFFF; padding:20px 24px;">
            <div style="font-size:11px; letter-spacing:0.22em; text-transform:uppercase; opacity:0.85;">HENLEY BOTANICALS</div>
            <h1 style="margin:6px 0 0; font-size:20px; font-weight:700;">GST Tax Invoice {{ $invoice->invoice_number }}</h1>
        </div>
        <div style="padding:24px; font-size:14px; line-height:1.6;">
            <p style="margin-top:0;">Dear {{ $invoice->buyer_business_name ?: $invoice->buyer_name }},</p>
            <p>Thank you for your order with <strong>{{ $invoice->seller_name }}</strong>. Your official GST Tax Invoice (PDF) is attached to this email.</p>

            <table style="width:100%; border-collapse:collapse; margin:16px 0; font-size:13px;">
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Invoice Number</td>
                    <td style="padding:6px 0; text-align:right; font-weight:700;">{{ $invoice->invoice_number }}</td>
                </tr>
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Issue Date</td>
                    <td style="padding:6px 0; text-align:right;">{{ $invoice->issued_at?->format('d M Y') }}</td>
                </tr>
                @if($invoice->buyer_gstin)
                    <tr>
                        <td style="padding:6px 0; color:#6E635B;">Buyer GSTIN (B2B)</td>
                        <td style="padding:6px 0; text-align:right; font-family:monospace;">{{ $invoice->buyer_gstin }}</td>
                    </tr>
                @endif
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Taxable Value</td>
                    <td style="padding:6px 0; text-align:right;">₹{{ number_format((float) $invoice->taxable_amount, 2) }}</td>
                </tr>
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Total GST ({{ $invoice->is_interstate ? 'IGST' : 'CGST + SGST' }})</td>
                    <td style="padding:6px 0; text-align:right;">₹{{ number_format((float) $invoice->total_tax_amount, 2) }}</td>
                </tr>
                <tr style="border-top:1px solid #E5DFD6;">
                    <td style="padding:10px 0; font-weight:700;">Grand Total</td>
                    <td style="padding:10px 0; text-align:right; font-weight:700; color:#4B1421; font-size:16px;">₹{{ number_format((float) $invoice->grand_total, 2) }}</td>
                </tr>
            </table>

            <p style="font-size:12px; color:#6E635B; margin-bottom:0;">
                Seller GSTIN: {{ $invoice->seller_gstin ?: '—' }} · Place of Supply: {{ $invoice->place_of_supply }}
            </p>
        </div>
    </div>
</body>
</html>
