<!DOCTYPE html>
<html lang="bs">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hitni ulaz — odobrenje</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f6;">
    @php
        $appName = config('app.name', 'Connect');
        $tz = config('app.timezone');
        $created = optional($req->created_at)->timezone($tz)->format('d.m.Y. H:i');
        $rows = [
            'Ime i prezime' => $req->full_name,
            'Broj lične karte' => $req->id_card_number,
            'Firma' => $req->company_name,
            'Vozilo' => $req->vehicle_registration ?: '—',
            'Zahtjev uputio' => optional($req->requestedBy)->name ?: '—',
            'Vrijeme zahtjeva' => $created ?: '—',
        ];
    @endphp

    <div style="display:none;font-size:1px;color:#f3f4f6;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">
        Nenajavljeno lice {{ $req->full_name }} ({{ $req->company_name }}) čeka na kapiji — potrebno odobrenje službe ZNR i PPZ.
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f4f6; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"
                       style="width:600px; max-width:600px; background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 1px 2px rgba(16,24,40,0.06);">
                    <tr>
                        <td style="background-color:#b91c1c; padding:20px 24px;">
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:14px; color:#fecaca;">{{ $appName }} · Treća lica</div>
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:20px; font-weight:700; color:#ffffff; margin-top:4px;">Zahtjev za hitni ulaz</div>
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#fecaca; margin-top:6px;">Nenajavljeno lice čeka na kapiji</div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:20px 24px 8px 24px; font-family:Arial,Helvetica,sans-serif; color:#0f172a;">
                            <div style="font-size:14px; line-height:22px; color:#334155;">
                                Poštovani,<br><br>
                                Na kapiji je lice koje nema najavu. Ulaz je moguć samo uz odobrenje službe ZNR i PPZ.
                                Odobrenje važi samo danas i samo za jedan ulaz.
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:8px 24px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
                                   style="border:1px solid #e5e7eb; border-radius:8px; font-family:Arial,Helvetica,sans-serif; font-size:13px;">
                                @foreach($rows as $label => $value)
                                    <tr>
                                        <td style="width:170px; background-color:#f1f5f9; color:#475569; padding:9px 12px; border-bottom:1px solid #e5e7eb;">{{ $label }}</td>
                                        <td style="padding:9px 12px; color:#0f172a; font-weight:600; border-bottom:1px solid #e5e7eb;">{{ $value }}</td>
                                    </tr>
                                @endforeach
                                <tr>
                                    <td style="width:170px; background-color:#f1f5f9; color:#475569; padding:9px 12px; vertical-align:top;">Razlog</td>
                                    <td style="padding:9px 12px; color:#0f172a;">{!! nl2br(e($req->reason)) !!}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:20px 24px 8px 24px;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="padding:0 6px;">
                                        <a href="{{ $approveUrl }}" style="display:inline-block; background-color:#15803d; color:#ffffff; font-family:Arial,Helvetica,sans-serif; font-size:15px; font-weight:700; text-decoration:none; padding:12px 28px; border-radius:8px;">Odobri ulaz</a>
                                    </td>
                                    <td style="padding:0 6px;">
                                        <a href="{{ $rejectUrl }}" style="display:inline-block; background-color:#b91c1c; color:#ffffff; font-family:Arial,Helvetica,sans-serif; font-size:15px; font-weight:700; text-decoration:none; padding:12px 28px; border-radius:8px;">Odbij</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:12px 24px 20px 24px; font-family:Arial,Helvetica,sans-serif; font-size:12px; line-height:18px; color:#64748b;">
                            Linkovi važe {{ $validHours }} sati. Za odluku se morate prijaviti u {{ $appName }} s funkcijom Šef PPZ ili PPZ.
                            Odluku s napomenom možete donijeti i na ekranu <a href="{{ $listUrl }}" style="color:#0e7490;">Hitni ulazi</a>.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
