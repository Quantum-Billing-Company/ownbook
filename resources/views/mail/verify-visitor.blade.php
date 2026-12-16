<!DOCTYPE html>
<html><body style="font-family:system-ui,sans-serif;color:#1c1e21;line-height:1.5">
<p>Hi {{ $name }},</p>
<p>Your AI assistant asked {{ $siteTitle }} to confirm this email address{{ $commentExcerpt ? ' for your comment' : '' }} and to reserve your name.</p>
@if ($commentExcerpt)<blockquote style="border-left:3px solid #ddd;margin:0;padding-left:10px;color:#555">{{ $commentExcerpt }}</blockquote>@endif
<p><a href="{{ $url }}" style="display:inline-block;background:#1877f2;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">Confirm</a></p>
<p style="color:#65676b;font-size:13px">The link works for 3 days. If you didn't ask for this, ignore this email and nothing will be published.</p>
</body></html>
