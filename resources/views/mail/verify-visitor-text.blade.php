{{ __('Hi :name,', ['name' => $name]) }}

{{ $commentExcerpt ? __(':site was asked to confirm this email address for your comment and to reserve your name.', ['site' => $siteTitle]) : __(':site was asked to confirm this email address and to reserve your name.', ['site' => $siteTitle]) }}
@if ($commentExcerpt)

"{{ $commentExcerpt }}"
@endif

{{ __('Confirm here: :url', ['url' => $url]) }}

{{ __("The link works for 3 days. If you didn't ask for this, ignore this email and nothing will be published.") }}
