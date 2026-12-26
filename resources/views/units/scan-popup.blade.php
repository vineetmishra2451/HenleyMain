<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $title }} — Henley</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(24, 20, 18, 0.72);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1f1916;
        }
        .popup {
            width: 100%;
            max-width: 390px;
            background: #FBF9F6;
            border-radius: 18px;
            border: 1px solid #E5DFD6;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
            padding: 24px 22px;
            text-align: center;
            animation: pop 0.22s ease-out;
        }
        @keyframes pop {
            from { opacity: 0; transform: translateY(10px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .brand {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.24em;
            color: #4B1421;
            text-transform: uppercase;
            margin-bottom: 14px;
        }
        .icon {
            width: 48px;
            height: 48px;
            margin: 0 auto 12px;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            font-weight: 700;
        }
        .icon.ok { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .icon.err { background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; }
        h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: #221A17;
        }
        p {
            margin: 8px 0 0;
            font-size: 13px;
            line-height: 1.5;
            color: #6E635B;
        }
        .actions {
            margin-top: 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .btn-primary {
            display: inline-block;
            width: 100%;
            padding: 11px 16px;
            border-radius: 10px;
            background: #4B1421;
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .btn-muted {
            display: inline-block;
            font-size: 12px;
            color: #6E635B;
            text-decoration: underline;
            padding: 4px;
        }
    </style>
</head>
<body>
    <div class="popup" role="dialog" aria-modal="true">
        <div class="brand">HENLEY</div>
        <div class="icon {{ $verified ? 'ok' : 'err' }}">
            {{ $verified ? '✓' : '!' }}
        </div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>

        <div class="actions">
            @if ($verified && ! empty($claimRewardUrl))
                @if (! empty($rewardClaimed))
                    <div style="padding:10px 14px;border-radius:10px;background:#fef3c7;color:#92400e;font-size:12px;font-weight:600;border:1px solid #fde68a;">
                        ★ Family Reward Points Already Claimed for This Pack
                    </div>
                @else
                    <a href="{{ $claimRewardUrl }}" class="btn-primary" style="background:linear-gradient(135deg,#b45309,#d97706);color:#fff;">
                        🎁 Claim +{{ $rewardPoints ?? 3 }} Henley Family Reward Points →
                    </a>
                @endif
            @endif
            <a href="{{ $storefrontUrl }}" class="btn-primary">Visit Henley Store</a>
            <a href="{{ url('/distributor/login') }}" class="btn-muted">Distributor / Store Staff? Sign in to log sale</a>
        </div>
    </div>
</body>
</html>
