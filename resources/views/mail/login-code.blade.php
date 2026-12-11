<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px 12px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:440px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden">
        <tr><td style="background:#0B3B66;color:#ffffff;padding:18px 24px;font-weight:bold;font-size:16px">{{ config('app.name', 'JERSIC WMS') }}</td></tr>
        <tr><td style="padding:24px">
            <p style="margin:0 0 12px;font-size:15px">Halo {{ $user->name }},</p>
            <p style="margin:0 0 16px;font-size:15px">Ada yang baru saja memasukkan password akun Anda. Ini kode verifikasi login:</p>
            <p style="margin:0 0 16px;text-align:center;font-size:34px;letter-spacing:10px;font-weight:bold;font-family:'Courier New',monospace;background:#f1f5f9;border-radius:12px;padding:14px 0">{{ $code }}</p>
            <p style="margin:0 0 8px;font-size:14px;color:#334155">Berlaku <strong>{{ $minutes }} menit</strong> dan hanya bisa dipakai sekali.</p>
            <p style="margin:0 0 8px;font-size:14px;color:#334155">Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku dari JERSIC.</p>
            <p style="margin:0;font-size:13px;color:#b91c1c"><strong>Bukan Anda yang sedang masuk?</strong> Berarti password Anda sudah diketahui orang lain. Abaikan email ini dan minta Owner mengganti password Anda.</p>
        </td></tr>
    </table>
</body>
</html>
