<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Pitstop Auto Hub Password Reset Code</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:15px;font-weight:800;letter-spacing:-0.02em;"><span style="color:#ffffff;">Pit</span><span style="color:#ef633b;">stop</span> <span style="font-size:10px;letter-spacing:2.4px;color:#94a3b8;font-weight:700;margin-left:4px;">AUTO HUB</span></div>
      <h2 style="margin:6px 0 0;font-size:20px;">Staff Password Reset</h2>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 14px;font-size:14px;line-height:1.6;">
        Hi <strong>{{ $user->name }}</strong>,
      </p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        Use the 6-digit verification code below to reset your Pitstop Auto Hub Staff Portal password. This code expires in 60 minutes.
      </p>
      <div style="margin:0 0 18px;padding:16px;text-align:center;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:10px;font-size:26px;font-weight:800;letter-spacing:6px;color:#0f172a;">
        {{ $code }}
      </div>
      <p style="margin:0;font-size:12px;color:#64748b;line-height:1.5;">
        If you did not request a password reset, you can safely ignore this message.
      </p>
    </div>
  </div>
</body>
</html>
