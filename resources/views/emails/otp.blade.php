<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>StreamMe verification</title>
</head>
<body style="margin:0;background:#f4f5f8;color:#181a21;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr><td align="center" style="padding:32px 12px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:white;border-radius:18px;border:1px solid #e5e7eb">
            <tr><td align="center" style="padding:36px 22px">
                <div style="font-size:24px;font-weight:bold;letter-spacing:-1px"><span style="background:#df2039;color:white;font-size:16px;padding:4px 9px;border-radius:7px">&#9654;</span> Stream<span style="color:#df2039">Me</span></div>
                <h1 style="font-size:22px;margin:30px 0 12px">{{ match ($purpose) {
                    'signup' => 'Verify your email', 'login' => 'Sign in to StreamMe', 'reset' => 'Reset your password',
                } }}</h1>
                <p style="font-size:15px;color:#545965">Enter this code in the browser where you requested it.</p>
                <div dir="ltr" style="margin:24px auto;padding:18px 0;background:#fff0f2;color:#bc1430;border-radius:12px;font:bold 32px monospace;letter-spacing:6px">{{ $otp }}</div>
                <p style="font-size:15px;line-height:1.5">This code expires in <strong>10 minutes</strong> and works once.</p>
                <p style="border-top:1px solid #eee;padding-top:20px;margin:22px 0 0;font-size:13px;color:#545965;line-height:1.6"><strong>Never share your code.</strong> StreamMe support will never ask for it. If you didn’t request this code, ignore this email.</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
