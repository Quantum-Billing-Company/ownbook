@extends('layouts.app', ['title' => $page->exists ? __('Edit page') : __('New page')])

@push('head')
<style>
    .page-form .toolbar { display:flex; flex-wrap:wrap; gap:4px; border:1px solid #ccd0d5; border-bottom:none; border-radius:6px 6px 0 0; padding:6px; background:#f7f8fa; position:sticky; top:0; z-index:5; }
    .page-form .toolbar button { border:1px solid transparent; background:none; border-radius:4px; padding:3px 8px; cursor:pointer; font:inherit; font-size:.9rem; }
    .page-form .toolbar button:hover { background:#fff; border-color:var(--line); }
    .page-form .toolbar button[aria-pressed=true] { background:#e7f3ff; color:var(--blue); font-weight:700; }
    .page-form .toolbar button:disabled { opacity:.35; cursor:default; }
    .page-form .toolbar [data-action=html] { margin-inline-start:auto; }
    .page-form .editor { min-height:380px; border:1px solid #ccd0d5; border-radius:0 0 6px 6px; padding:14px; background:#fff; overflow:auto; }
    .page-form .editor:empty::before { content:attr(data-placeholder); color:var(--muted); }
    .page-form .editor img { max-width:100%; }
    .page-form .editor figure[data-embed] { background:#f0f2f5; border:1px dashed #b0b3b8; border-radius:8px; padding:14px; color:var(--muted); word-break:break-all; }
    .page-form .editor figure[data-embed]::before { content:'▶ ' attr(data-embed); }
    .page-form textarea[name=html] { min-height:380px; font-family:ui-monospace,Consolas,monospace; font-size:.9rem; }
    .page-form.visual textarea[name=html] { display:none; }
    .page-form:not(.visual) .editor { display:none; }
</style>
@endpush

@section('body')
<div class="layout single">
    <main>
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
        <form class="card page-form" id="page-form" method="post" action="{{ $page->exists ? route('pages.update', $page) : route('pages.store') }}" data-upload-url="{{ route('composer.upload') }}">
            @csrf
            <p class="meta" style="margin:0"><a href="{{ route('pages') }}">{{ __('Pages') }}</a></p>
            <h1 style="margin-top:0">{{ $page->exists ? __('Edit page') : __('New page') }}</h1>
            <label for="page-title">{{ __('Page title') }}</label>
            <input type="text" id="page-title" name="title" value="{{ old('title', $page->title) }}" required maxlength="190" dir="auto" style="font-size:1.2rem;font-weight:700;margin-bottom:12px">
            <div class="toolbar" hidden>
                <button type="button" data-cmd="bold" title="{{ __('Bold') }}"><b>B</b></button>
                <button type="button" data-cmd="italic" title="{{ __('Italic') }}"><i>I</i></button>
                <button type="button" data-cmd="underline" title="{{ __('Underline') }}"><u>U</u></button>
                <button type="button" data-block="h2" title="{{ __('Heading') }}">H2</button>
                <button type="button" data-block="h3" title="{{ __('Smaller heading') }}">H3</button>
                <button type="button" data-block="blockquote" title="{{ __('Quote') }}">❝</button>
                <button type="button" data-block="p" title="{{ __('Normal text') }}">¶</button>
                <button type="button" data-cmd="insertUnorderedList" title="{{ __('Bulleted list') }}">• {{ __('List') }}</button>
                <button type="button" data-cmd="insertOrderedList" title="{{ __('Numbered list') }}">1. {{ __('List') }}</button>
                <button type="button" data-action="link" title="{{ __('Add a link') }}">🔗 {{ __('Link') }}</button>
                <button type="button" data-action="image" title="{{ __('Add a picture') }}">🖼 {{ __('Picture') }}</button>
                <button type="button" data-action="embed" title="{{ __('Add a video or audio player') }}">▶ {{ __('Video / audio') }}</button>
                <button type="button" data-cmd="insertHorizontalRule" title="{{ __('Divider') }}">―</button>
                <button type="button" data-cmd="removeFormat" title="{{ __('Clear formatting') }}">✕ {{ __('Format') }}</button>
                <button type="button" data-action="html" aria-pressed="false">&lt;/&gt; HTML</button>
            </div>
            <div class="editor article-body" contenteditable="true" dir="auto" role="textbox" aria-multiline="true" aria-label="{{ __('Page text') }}" data-placeholder="{{ __('Write your page. Paste text and pictures, or use the buttons above.') }}"></div>
            <textarea name="html" dir="auto" rows="18" aria-label="HTML">{{ old('html', $page->editorHtml()) }}</textarea>
            <input type="file" id="page-image" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
            <p class="meta">{{ __('The HTML button lets you write HTML with inline styles. Scripts and forms are removed for safety.') }}</p>

            <label>{{ __('Show a link in') }}</label>
            <div style="display:flex;gap:20px;flex-wrap:wrap">
                @foreach (['show_in_menu' => __('Header'), 'show_in_sidebar' => __('Sidebar'), 'show_in_footer' => __('Footer')] as $field => $label)
                    <label class="check" style="margin:0"><input type="checkbox" name="{{ $field }}" value="1" @checked($errors->any() ? old($field) : $page->{$field})> {{ $label }}</label>
                @endforeach
            </div>
            <label for="page-slug">{{ __('Page address') }}</label>
            <div dir="ltr" style="display:flex;align-items:center;gap:4px"><span class="meta">{{ url('/p') }}/</span><input type="text" id="page-slug" name="slug" value="{{ old('slug', $page->slug) }}" maxlength="100" style="flex:1;min-width:0"></div>
            <label class="check"><input type="checkbox" name="draft" value="1" @checked($errors->any() ? old('draft') : ! $page->is_published)> {{ __('Save as a draft') }}</label>
            <p style="margin-bottom:0"><button class="btn" type="submit">{{ __('Save page') }}</button></p>
        </form>
    </main>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/page-editor.js') }}?v={{ config('app.version') }}" defer></script>
@endpush
