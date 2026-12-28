<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::direction(app()->getLocale()) }}"><body style="font-family:system-ui,'Noto Sans Arabic',Tahoma,sans-serif;color:#1c1e21;line-height:1.5">
<p>{{ __('Hi :name,', ['name' => $name]) }}</p>
<p>{{ $commentExcerpt ? __(':site was asked to confirm this email address for your comment and to reserve your name.', ['site' => $siteTitle]) : __(':site was asked to confirm this email address and to reserve your name.', ['site' => $siteTitle]) }}</p>
@if ($commentExcerpt)<blockquote style="border-inline-start:3px solid #ddd;margin:0;padding-inline-start:10px;color:#555">{{ $commentExcerpt }}</blockquote>@endif
<p><a href="{{ $url }}" style="display:inline-block;background:#1877f2;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">{{ __('Confirm') }}</a></p>
<p style="color:#65676b;font-size:13px">{{ __("The link works for 3 days. If you didn't ask for this, ignore this email and nothing will be published.") }}</p>
</body></html>
