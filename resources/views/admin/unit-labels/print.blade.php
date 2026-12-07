<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Henley QR Labels — {{ $title }}</title>
    @vite(['resources/js/unit-qr.js'])
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f3f4f6;
            color: #111827;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 30;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #18181b;
            color: #fff;
            padding: 12px 20px;
            border-bottom: 1px solid #27272a;
        }
        .toolbar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 8px;
            border: 1px solid #3f3f46;
            background: #27272a;
            color: #f4f4f5;
            text-decoration: none;
            cursor: pointer;
        }
        .btn.active {
            background: #4B1421;
            border-color: #E6C687;
            color: #fff;
        }
        .btn-primary {
            background: #4B1421;
            border-color: #4B1421;
            color: #fff;
        }
        .btn-primary:hover { background: #641b2c; }
        .sheet-wrap {
            padding: 20px;
            display: flex;
            justify-content: center;
        }

        /* A4 Layouts */
        .sheet.a4-24, .sheet.a4-40 {
            width: 210mm;
            background: #fff;
            padding: 8mm;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.08);
            display: grid;
            gap: 3mm;
        }
        .sheet.a4-24 { grid-template-columns: repeat(3, 1fr); }
        .sheet.a4-40 { grid-template-columns: repeat(4, 1fr); gap: 2mm; }

        .label-card {
            border: 1px dashed #d1d5db;
            border-radius: 4px;
            padding: 3mm;
            display: flex;
            align-items: center;
            gap: 3mm;
            background: #fff;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .a4-24 .label-card { min-height: 33mm; }
        .a4-40 .label-card { min-height: 26mm; padding: 2mm; gap: 2mm; }

        .qr-box {
            width: 22mm;
            height: 22mm;
            flex-shrink: 0;
        }
        .a4-40 .qr-box { width: 17mm; height: 17mm; }

        .meta { min-width: 0; flex: 1; }
        .brand {
            font-size: 7pt;
            font-weight: 800;
            letter-spacing: 0.18em;
            color: #4B1421;
            text-transform: uppercase;
        }
        .prod-name {
            font-size: 8.5pt;
            font-weight: 700;
            line-height: 1.2;
            margin-top: 1px;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        .a4-40 .prod-name { font-size: 7.5pt; }
        .variant {
            font-size: 7pt;
            color: #4b5563;
            margin-top: 1px;
        }
        .code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 8.5pt;
            font-weight: 800;
            letter-spacing: 0.04em;
            margin-top: 3px;
            color: #111827;
        }
        .a4-40 .code { font-size: 7.5pt; }
        .batch-mrp {
            font-size: 6.5pt;
            color: #6b7280;
            margin-top: 1px;
        }

        /* Thermal Roll Layouts */
        .sheet.thermal-50x25, .sheet.thermal-50x50 {
            display: flex;
            flex-direction: column;
            gap: 4mm;
            align-items: center;
        }
        .sheet.thermal-50x25 .label-card {
            width: 50mm;
            height: 25mm;
            padding: 2mm;
            gap: 2mm;
            border: 1px solid #d1d5db;
        }
        .sheet.thermal-50x25 .qr-box { width: 19mm; height: 19mm; }
        .sheet.thermal-50x25 .prod-name { font-size: 7pt; }
        .sheet.thermal-50x25 .code { font-size: 7.5pt; }

        .sheet.thermal-50x50 .label-card {
            width: 50mm;
            height: 50mm;
            padding: 3mm;
            flex-direction: column;
            justify-content: center;
            text-align: center;
            gap: 1.5mm;
            border: 1px solid #d1d5db;
        }
        .sheet.thermal-50x50 .qr-box { width: 25mm; height: 25mm; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet-wrap { padding: 0; }
            .sheet.a4-24, .sheet.a4-40 { box-shadow: none; width: 100%; }
            .sheet.thermal-50x25 .label-card,
            .sheet.thermal-50x50 .label-card {
                border: none;
                page-break-after: always;
                break-after: page;
            }
            @if($layout === 'thermal-50x25')
                @page { size: 50mm 25mm; margin: 0; }
            @elseif($layout === 'thermal-50x50')
                @page { size: 50mm 50mm; margin: 0; }
            @else
                @page { size: A4 portrait; margin: 6mm; }
            @endif
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div class="toolbar-group">
            <strong style="letter-spacing: 0.12em;">HENLEY QR LABELS</strong>
            <span style="font-size: 12px; color: #a1a1aa;">{{ $title }} · {{ $units->count() }} sticker(s)</span>
        </div>

        <div class="toolbar-group">
            @foreach(['a4-24' => 'A4 (24/page)', 'a4-40' => 'A4 (40/page)', 'thermal-50x25' => 'Thermal 50×25mm', 'thermal-50x50' => 'Thermal 50×50mm'] as $key => $label)
                <a
                    href="{{ route('admin.unit-labels.print', array_merge($basePrintQuery, ['layout' => $key])) }}"
                    class="btn {{ $layout === $key ? 'active' : '' }}"
                >{{ $label }}</a>
            @endforeach
            <a href="{{ $csvUrl }}" class="btn">Download CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Print / Save PDF</button>
        </div>
    </div>

    <div class="sheet-wrap">
        <div class="sheet {{ $layout }}">
            @foreach($units as $unit)
                <div class="label-card">
                    <div class="qr-box" data-henley-qr="{{ $unit->qrUrl() }}"></div>
                    <div class="meta">
                        <div class="brand">HENLEY</div>
                        <div class="prod-name">{{ $unit->variant?->product?->name ?? 'Henley Tea' }}</div>
                        <div class="variant">{{ $unit->variant?->option_label ?? 'Standard' }} · ₹{{ number_format((float) ($unit->variant?->price ?? 0), 0) }}</div>
                        <div class="code">{{ $unit->unit_code }}</div>
                        @if($unit->batch?->batch_code)
                            <div class="batch-mrp">
                                {{ $unit->batch->batch_code }}
                                @if($unit->batch->expires_at)
                                    · Exp {{ $unit->batch->expires_at->format('M Y') }}
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</body>
</html>
