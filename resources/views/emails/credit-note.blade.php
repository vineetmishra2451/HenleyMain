<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>GST Credit Note {{ $creditNote->credit_note_number }}</title>
</head>
<body style="margin:0; padding:24px; background:#FBF9F6; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color:#221A17;">
    <div style="max-width:600px; margin:0 auto; background:#FFFFFF; border:1px solid #E5DFD6; border-radius:12px; overflow:hidden;">
        <div style="background:#941F2E; color:#FFFFFF; padding:20px 24px;">
            <div style="font-size:11px; letter-spacing:0.22em; text-transform:uppercase; opacity:0.85;">HENLEY BOTANICALS</div>
            <h1 style="margin:6px 0 0; font-size:20px; font-weight:700;">GST Credit Note {{ $creditNote->credit_note_number }}</h1>
        </div>
        <div style="padding:24px; font-size:14px; line-height:1.6;">
            <p style="margin-top:0;">Dear {{ $creditNote->invoice?->buyer_business_name ?: ($creditNote->invoice?->buyer_name ?? 'Customer') }},</p>
            <p>A GST Credit Note has been issued against Invoice <strong>{{ $creditNote->invoice?->invoice_number }}</strong> for <strong>{{ $creditNote->reason->label() }}</strong>. Your official Credit Note PDF is attached.</p>

            <table style="width:100%; border-collapse:collapse; margin:16px 0; font-size:13px;">
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Credit Note #</td>
                    <td style="padding:6px 0; text-align:right; font-weight:700;">{{ $creditNote->credit_note_number }}</td>
                </tr>
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">Taxable Credit</td>
                    <td style="padding:6px 0; text-align:right;">₹{{ number_format((float) $creditNote->taxable_amount, 2) }}</td>
                </tr>
                <tr>
                    <td style="padding:6px 0; color:#6E635B;">GST Credit</td>
                    <td style="padding:6px 0; text-align:right;">₹{{ number_format((float) $creditNote->total_tax_amount, 2) }}</td>
                </tr>
                <tr style="border-top:1px solid #E5DFD6;">
                    <td style="padding:10px 0; font-weight:700;">Total Credited</td>
                    <td style="padding:10px 0; text-align:right; font-weight:700; color:#941F2E; font-size:16px;">₹{{ number_format((float) $creditNote->total_amount, 2) }}</td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
