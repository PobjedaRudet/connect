<!DOCTYPE html>
<html lang="bs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Treća lica — obuke i najave koje ističu</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f6;">
    @php
        $appName = config('app.name', 'Connect');
        $th = 'font-family:Arial,Helvetica,sans-serif; font-size:12px; color:#475569; text-align:left; padding:8px; border-bottom:1px solid #e2e8f0; background-color:#f8fafc;';
        $td = 'font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#0f172a; padding:8px; border-bottom:1px solid #f1f5f9; vertical-align:top;';
        $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d.m.Y.') : '—';
    @endphp

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f4f6; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="680" cellspacing="0" cellpadding="0" border="0"
                       style="width:680px; max-width:680px; background-color:#ffffff; border-radius:12px; overflow:hidden;">
                    <tr>
                        <td style="background-color:#0e7490; padding:20px 24px;">
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:14px; color:#cffafe;">{{ $appName }} · Treća lica</div>
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:20px; font-weight:700; color:#ffffff; margin-top:4px;">Obuke i najave koje ističu</div>
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#cffafe; margin-top:6px;">Period: {{ $from->format('d.m.Y.') }} – {{ $until->format('d.m.Y.') }}</div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:20px 24px 8px;">
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:16px; font-weight:700; color:#0f172a;">
                                Obuka o mjerama zaštite ističe ({{ count($persons) }})
                            </div>
                            @if (count($persons))
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:10px; border-collapse:collapse;">
                                    <tr>
                                        <th style="{{ $th }}">Rb.</th>
                                        <th style="{{ $th }}">Lice</th>
                                        <th style="{{ $th }}">Firma</th>
                                        <th style="{{ $th }}">Obuka važi do</th>
                                        <th style="{{ $th }}">Najava važi do</th>
                                    </tr>
                                    @foreach ($persons as $i => $p)
                                        <tr>
                                            <td style="{{ $td }}">{{ $i + 1 }}.</td>
                                            <td style="{{ $td }}">{{ $p['full_name'] }}<br><span style="color:#64748b; font-size:12px;">LK {{ $p['id_card_number'] }}</span></td>
                                            <td style="{{ $td }}">{{ $p['company'] ?? '—' }}</td>
                                            <td style="{{ $td }} font-weight:700;">{{ $fmt($p['valid_until']) }}</td>
                                            <td style="{{ $td }}">{{ $p['announcement_valid_to'] ? $fmt($p['announcement_valid_to']) : 'nema važeće najave' }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @else
                                <div style="font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#64748b; margin-top:6px;">Nijednom licu obuka ne ističe u ovom periodu.</div>
                            @endif
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:20px 24px 8px;">
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:16px; font-weight:700; color:#0f172a;">
                                Najave kojima ističe period važenja ({{ count($announcements) }})
                            </div>
                            @if (count($announcements))
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:10px; border-collapse:collapse;">
                                    <tr>
                                        <th style="{{ $th }}">Broj</th>
                                        <th style="{{ $th }}">Firma</th>
                                        <th style="{{ $th }}">Usluga</th>
                                        <th style="{{ $th }}">Važi</th>
                                        <th style="{{ $th }}">Lica / vozila</th>
                                    </tr>
                                    @foreach ($announcements as $a)
                                        <tr>
                                            <td style="{{ $td }}">{{ $a['form_number'] ?: '—' }}</td>
                                            <td style="{{ $td }}">{{ $a['company'] ?? '—' }}</td>
                                            <td style="{{ $td }}">{{ $a['service'] }}</td>
                                            <td style="{{ $td }}">{{ $fmt($a['valid_from']) }} – <strong>{{ $fmt($a['valid_to']) }}</strong></td>
                                            <td style="{{ $td }}">{{ $a['persons_count'] }} / {{ $a['vehicles_count'] }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @else
                                <div style="font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#64748b; margin-top:6px;">Nijedna najava ne ističe u ovom periodu.</div>
                            @endif
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:16px 24px 24px;">
                            <a href="{{ $linkNajave }}" style="display:inline-block; background-color:#0e7490; color:#ffffff; text-decoration:none; font-family:Arial,Helvetica,sans-serif; font-size:13px; font-weight:700; padding:10px 16px; border-radius:8px;">Otvori najave</a>
                            <a href="{{ $linkLica }}" style="display:inline-block; margin-left:8px; color:#0e7490; font-family:Arial,Helvetica,sans-serif; font-size:13px; font-weight:700; padding:10px 4px;">Spisak lica</a>
                            <div style="font-family:Arial,Helvetica,sans-serif; font-size:12px; color:#94a3b8; margin-top:16px;">
                                Automatski mjesečni podsjetnik. Obuka se obnavlja novom edukacijom na kapiji; nova najava se unosi u modulu Treća lica.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
