@props(['title' => 'Lotus Andalan Sekuritas'])
@php
    // Palet brand Lotus (lihat sekuritas-infra/DESIGN_DANAPATHI.md)
    $navy = '#252B61'; $blue = '#252B61'; $gold = '#89B935'; $slate = '#F5F7FB';
    $logo = rtrim(config('app.frontend_url'), '/') . '/logo-white.png';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $slate }};font-family:Helvetica,Arial,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $slate }};padding:24px 0;">
        <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 8px 30px rgba(15,53,103,.08);">
                <tr>
                    <td style="background:linear-gradient(135deg,#1C2150 0%,{{ $navy }} 55%,#2D3577 100%);padding:24px 32px;">
                        <img src="{{ $logo }}" alt="Lotus Andalan Sekuritas" height="44" style="display:block;height:44px;width:auto;border:0;">
                    </td>
                </tr>
                <tr><td style="padding:32px;font-size:15px;line-height:24px;">
                    {{ $slot }}
                </td></tr>
                <tr>
                    <td style="background:#252B61;padding:24px 32px;color:#dbe4ef;font-size:12px;line-height:20px;">
                        <strong style="color:#fff;">PT Lotus Andalan Sekuritas</strong><br>
                        Berizin &amp; Diawasi oleh Otoritas Jasa Keuangan (OJK).<br>
                        Email ini dikirim otomatis, mohon tidak membalas. &copy; {{ date('Y') }} Lotus Andalan Sekuritas.
                    </td>
                </tr>
            </table>
            <p style="color:#9aa4b2;font-size:11px;margin:16px 0 0;">Investasi di pasar modal mengandung risiko. Kinerja masa lalu tidak mencerminkan kinerja masa depan. Email demo — bukan dari PT Lotus Andalan Sekuritas.</p>
        </td></tr>
    </table>
</body>
</html>
