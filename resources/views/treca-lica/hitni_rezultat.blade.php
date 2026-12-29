<!DOCTYPE html>
<html lang="bs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hitni ulaz — {{ config('app.name', 'Connect') }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { background: #f3f4f6; font-family: Arial, Helvetica, sans-serif; min-height: 100vh;
               display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); max-width: 480px; width: 100%; overflow: hidden; }
        .header { padding: 20px 24px; }
        .header.success { background: #166534; }
        .header.warning { background: #b45309; }
        .header.error { background: #991b1b; }
        .header .app { font-size: 13px; color: #e2e8f0; margin-bottom: 4px; }
        .header h1 { font-size: 20px; font-weight: 700; color: #fff; }
        .body { padding: 24px; font-size: 14px; line-height: 22px; color: #334155; }
        .body p { margin-bottom: 12px; }
        .meta { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; margin-top: 16px; font-size: 13px; }
        .meta-row { display: flex; border-bottom: 1px solid #e5e7eb; }
        .meta-row:last-child { border-bottom: none; }
        .meta-label { width: 140px; flex-shrink: 0; background: #f1f5f9; color: #475569; padding: 9px 12px; }
        .meta-value { padding: 9px 12px; color: #0f172a; font-weight: 600; }
        .footer { padding: 14px 24px; background: #f8fafc; font-size: 12px; color: #64748b; }
        .footer a { color: #0e7490; }
    </style>
</head>
<body>
    @php
        $appName = config('app.name', 'Connect');
        $tone = $tone ?? 'error';
    @endphp
    <div class="card">
        <div class="header {{ $tone }}">
            <div class="app">{{ $appName }} · Treća lica</div>
            <h1>{{ $title ?? 'Hitni ulaz' }}</h1>
        </div>
        <div class="body">
            <p>{{ $message ?? '' }}</p>
            @if(!empty($req))
                <div class="meta">
                    <div class="meta-row"><div class="meta-label">Lice</div><div class="meta-value">{{ $req->full_name }}</div></div>
                    <div class="meta-row"><div class="meta-label">Broj LK</div><div class="meta-value">{{ $req->id_card_number }}</div></div>
                    <div class="meta-row"><div class="meta-label">Firma</div><div class="meta-value">{{ $req->company_name }}</div></div>
                    <div class="meta-row"><div class="meta-label">Status</div><div class="meta-value">{{ \App\Models\ThirdPartyEmergencyRequest::statusLabel($req->status) }}</div></div>
                    @if($req->decided_at)
                        <div class="meta-row"><div class="meta-label">Odlučio</div><div class="meta-value">{{ optional($req->decidedBy)->name ?? '—' }}, {{ $req->decided_at->timezone(config('app.timezone'))->format('d.m.Y. H:i') }}</div></div>
                    @endif
                </div>
            @endif
        </div>
        <div class="footer">
            <a href="{{ route('treca-lica.hitni.index') }}">Otvori ekran Hitni ulazi</a> (napomena uz odluku, istorija).
        </div>
    </div>
</body>
</html>
