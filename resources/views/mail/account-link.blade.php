<!DOCTYPE html>
<html><body style="font-family:system-ui,sans-serif;color:#1c1e21;line-height:1.5">
<p>Hi {{ $name }},</p>
<p>{{ $viaAssistant ? 'Your AI assistant asked to make you a member account on' : 'You asked to make a member account on' }} {{ $siteTitle }}. Open the link to confirm this email address, choose a password and set up two-factor sign-in.</p>
<p><a href="{{ $url }}" style="display:inline-block;background:#1877f2;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">Finish signing up</a></p>
<p style="color:#65676b;font-size:13px">The link works for 2 days. If you didn't ask for this, ignore this email and no account is made.</p>
</body></html>
