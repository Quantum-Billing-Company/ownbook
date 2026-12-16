Hi {{ $name }},

Your AI assistant asked {{ $siteTitle }} to confirm this email address{{ $commentExcerpt ? ' for your comment' : '' }} and to reserve your name.
@if ($commentExcerpt)

"{{ $commentExcerpt }}"
@endif

Confirm here: {{ $url }}

The link works for 3 days. If you didn't ask for this, ignore this email and nothing will be published.
