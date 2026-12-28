{{ __('Hi :name,', ['name' => $name]) }}

{{ $viaAssistant ? __('Your AI assistant asked to make you a member account on :site. Open the link to confirm this email address, choose a password and set up two-factor sign-in.', ['site' => $siteTitle]) : __('You asked to make a member account on :site. Open the link to confirm this email address, choose a password and set up two-factor sign-in.', ['site' => $siteTitle]) }}

{{ $url }}

{{ __("The link works for 2 days. If you didn't ask for this, ignore this email and no account is made.") }}
