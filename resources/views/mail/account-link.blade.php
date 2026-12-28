<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::direction(app()->getLocale()) }}"><body style="font-family:system-ui,'Noto Sans Arabic',Tahoma,sans-serif;color:#1c1e21;line-height:1.5">
<p>{{ __('Hi :name,', ['name' => $name]) }}</p>
<p>{{ $viaAssistant ? __('Your AI assistant asked to make you a member account on :site. Open the link to confirm this email address, choose a password and set up two-factor sign-in.', ['site' => $siteTitle]) : __('You asked to make a member account on :site. Open the link to confirm this email address, choose a password and set up two-factor sign-in.', ['site' => $siteTitle]) }}</p>
<p><a href="{{ $url }}" style="display:inline-block;background:#1877f2;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">{{ __('Finish signing up') }}</a></p>
<p style="color:#65676b;font-size:13px">{{ __("The link works for 2 days. If you didn't ask for this, ignore this email and no account is made.") }}</p>
</body></html>
