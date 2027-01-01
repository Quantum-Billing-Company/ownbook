{{-- The owner edits one post: text, title, link, category, hashtags, comments, pictures and files. --}}
@extends('layouts.app', ['title' => __('Edit post')])
@php($html = $post->isHtml())

@push('head')
<style>
    .post-edit textarea[name=body] { min-height:200px; resize:vertical; }
    .post-edit .toolbar { display:flex; flex-wrap:wrap; gap:4px; border:1px solid #ccd0d5; border-bottom:none; border-radius:6px 6px 0 0; padding:6px; background:#f7f8fa; position:sticky; top:0; z-index:5; }
    .post-edit .toolbar button { border:1px solid transparent; background:none; border-radius:4px; padding:3px 8px; cursor:pointer; font:inherit; font-size:.9rem; }
    .post-edit .toolbar button:hover { background:#fff; border-color:var(--line); }
    .post-edit .toolbar button[aria-pressed=true] { background:#e7f3ff; color:var(--blue); font-weight:700; }
    .post-edit .toolbar button:disabled { opacity:.35; cursor:default; }
    .post-edit .toolbar [data-action=html] { margin-inline-start:auto; }
    .post-edit .editor { min-height:300px; border:1px solid #ccd0d5; border-radius:0 0 6px 6px; padding:14px; background:#fff; overflow:auto; }
    .post-edit .editor:empty::before { content:attr(data-placeholder); color:var(--muted); }
    .post-edit .editor img { max-width:100%; }
    .post-edit .editor figure[data-embed] { background:#f0f2f5; border:1px dashed #b0b3b8; border-radius:8px; padding:14px; color:var(--muted); word-break:break-all; }
    .post-edit .editor figure[data-embed]::before { content:'▶ ' attr(data-embed); }
    .post-edit textarea[name=html] { min-height:300px; font-family:ui-monospace,Consolas,monospace; font-size:.9rem; }
    .post-edit.visual textarea[name=html] { display:none; }
    .post-edit.html-post:not(.visual) .editor { display:none; }
    .post-edit .row2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .post-edit .att-list { display:flex; flex-wrap:wrap; gap:10px; margin:6px 0; }
    .post-edit .att { width:130px; background:var(--bg); border-radius:8px; padding:6px; font-size:.85rem; }
    .post-edit .att img { width:100%; height:90px; object-fit:cover; border-radius:6px; display:block; }
    .post-edit .att .name { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; margin:4px 0; }
    .post-edit .att .check { margin:0; color:#b3261e; }
    .post-edit .actions { display:flex; gap:14px; align-items:center; margin-top:16px; }
    @media (max-width:600px) { .post-edit .row2 { grid-template-columns:1fr; } }
</style>
@endpush

@section('body')
<div class="layout single">
    <main>
        @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
        <form class="card post-edit {{ $html ? 'html-post' : '' }}" @if ($html) id="page-form" @endif method="post" action="{{ route('post.update', $post) }}" enctype="multipart/form-data" data-upload-url="{{ route('composer.upload') }}">
            @csrf
            <p class="meta" style="margin:0"><a href="{{ $post->url() }}">{{ __('Back to the post') }}</a></p>
            <h1 style="margin-top:0">{{ __('Edit post') }}</h1>

            @if ($html || filled($post->title))
                <label for="edit-title">{{ __('Title') }}</label>
                <input type="text" id="edit-title" name="title" value="{{ old('title', $post->title) }}" maxlength="200" dir="auto" style="font-size:1.2rem;font-weight:700">
            @endif

            @if ($html)
                <label>{{ __('Text') }}</label>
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
                <div class="editor article-body" contenteditable="true" dir="auto" role="textbox" aria-multiline="true" aria-label="{{ __('Text') }}" data-placeholder="{{ __('Write your article. Paste text, pictures and links, or use the buttons above.') }}"></div>
                <textarea name="html" dir="auto" rows="16" aria-label="HTML">{{ old('html', $post->body) }}</textarea>
                <input type="file" id="page-image" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
            @else
                <label for="edit-body">{{ __('Text') }}</label>
                <textarea id="edit-body" name="body" rows="8" dir="auto">{{ old('body', $post->body) }}</textarea>
            @endif

            <label for="edit-link">{{ __('Link') }}</label>
            <input type="text" id="edit-link" name="link_url" inputmode="url" dir="ltr" value="{{ old('link_url', $post->link_url) }}" placeholder="https://">

            <div class="row2">
                <div><label for="edit-category">{{ __('Category') }}</label><input type="text" id="edit-category" name="category" list="edit-categories" value="{{ old('category', $post->category?->name) }}" placeholder="{{ __('Leave empty to sort later') }}"></div>
                <div><label for="edit-hashtags">{{ __('Hashtags') }}</label><input type="text" id="edit-hashtags" name="hashtags" dir="auto" value="{{ old('hashtags', $post->hashtags->map(fn ($t) => '#'.$t->name)->implode(' ')) }}" placeholder="#travel #food"></div>
            </div>
            <datalist id="edit-categories">@foreach (\App\Models\Category::orderBy('name')->pluck('name') as $cat)<option value="{{ $cat }}">@endforeach</datalist>
            <label class="check"><input type="checkbox" name="allow_comments" value="1" @checked($errors->any() ? old('allow_comments') : $post->allow_comments)> {{ __('Allow comments') }}</label>

            <label>{{ __('Pictures and files') }}</label>
            @if ($post->attachments->isNotEmpty())
                <div class="att-list">
                    @foreach ($post->attachments as $att)
                        <div class="att">
                            @if ($att->kind === 'image')<img src="{{ $att->url() }}" alt="" loading="lazy">
                            @elseif ($att->kind === 'video' && $att->poster_path)<img src="{{ $att->posterUrl() }}" alt="" loading="lazy">@endif
                            <span class="name" title="{{ $att->original_name }}">{{ $att->kind === 'image' ? '🖼' : ($att->kind === 'video' ? '🎬' : ($att->kind === 'audio' ? '🎵' : '📎')) }} {{ $att->original_name ?: basename($att->path) }}</span>
                            <label class="check"><input type="checkbox" name="remove[]" value="{{ $att->id }}" @checked(in_array($att->id, (array) old('remove', [])))> {{ __('Remove') }}</label>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="row2">
                <div><label for="edit-images" style="font-weight:400">🖼 {{ __('Add pictures') }}</label><input type="file" id="edit-images" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple></div>
                <div><label for="edit-files" style="font-weight:400">📎 {{ __('Add files') }}</label><input type="file" id="edit-files" name="files[]" accept="{{ \App\Support\Uploads::acceptedFileExtensions() }}" multiple></div>
            </div>
            <p class="meta">{{ __('The date and the link to the original post stay the same.') }}</p>

            <div class="actions">
                <button class="btn" type="submit">{{ __('Save changes') }}</button>
                <a href="{{ $post->url() }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </main>
</div>
@endsection

@if ($html)
@push('scripts')
<script src="{{ asset('js/page-editor.js') }}?v={{ config('app.version') }}" defer></script>
@endpush
@endif
