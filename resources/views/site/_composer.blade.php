{{-- The owner's composer: post, article, pictures, audio, recording, files, links and pasted Facebook posts. --}}
@php($uploadLimit = $uploadLimit ?? (function () { $b = fn ($v) => (int) $v * match (strtolower(substr(trim($v), -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 }; $l = array_filter([$b((string) ini_get('upload_max_filesize')), $b((string) ini_get('post_max_size'))]); return $l ? min($l) : 0; })())
<style>
    .composer .tabs { display:flex; gap:6px; margin-bottom:10px; }
    .composer .tabs button { border:none; background:var(--bg); border-radius:16px; padding:6px 14px; font:inherit; font-weight:600; cursor:pointer; }
    .composer .tabs button.on { background:#e7f3ff; color:var(--blue); }
    .composer textarea[name=body] { border:none; background:var(--bg); border-radius:10px; font-size:1.05rem; resize:vertical; min-height:80px; }
    .composer .toolbar { display:flex; flex-wrap:wrap; gap:4px; border:1px solid #ccd0d5; border-bottom:none; border-radius:6px 6px 0 0; padding:6px; background:#f7f8fa; }
    .composer .toolbar button { border:1px solid transparent; background:none; border-radius:4px; padding:3px 8px; cursor:pointer; font:inherit; font-size:.9rem; }
    .composer .toolbar button:hover { background:#fff; border-color:var(--line); }
    .composer .editor { min-height:260px; border:1px solid #ccd0d5; border-radius:0 0 6px 6px; padding:12px; background:#fff; overflow:auto; }
    .composer .editor:empty::before { content:attr(data-placeholder); color:var(--muted); }
    .composer .editor img { max-width:100%; }
    .composer .editor figure[data-embed] { background:#f0f2f5; border:1px dashed #b0b3b8; border-radius:8px; padding:14px; color:var(--muted); }
    .composer .thumbs { display:flex; flex-wrap:wrap; gap:8px; margin:10px 0; }
    .composer .thumb { position:relative; width:96px; height:96px; border-radius:8px; overflow:hidden; background:var(--bg); }
    .composer .thumb img { width:100%; height:100%; object-fit:cover; }
    .composer .thumb button, .composer .x { position:absolute; top:4px; inset-inline-end:4px; background:rgba(0,0,0,.6); color:#fff; border:none; border-radius:50%; width:22px; height:22px; cursor:pointer; line-height:22px; padding:0; }
    .composer .actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; border-top:1px solid var(--line); padding-top:10px; margin-top:10px; }
    .composer .actions .pick { border:none; background:none; font:inherit; color:var(--muted); font-weight:600; cursor:pointer; padding:6px 10px; border-radius:6px; }
    .composer .actions .pick:hover { background:var(--bg); }
    .composer .actions .pick.rec { color:#b3261e; }
    .composer .actions .btn { margin-inline-start:auto; }
    .composer .link-box { position:relative; }
    .composer .file-list { list-style:none; padding:0; margin:8px 0; }
    .composer .file-list li { display:flex; gap:8px; align-items:center; background:var(--bg); border-radius:6px; padding:6px 10px; margin-bottom:4px; font-size:.9rem; }
    .composer .file-list li button { margin-inline-start:auto; border:none; background:none; cursor:pointer; }
    .composer details.more summary { cursor:pointer; color:var(--muted); font-size:.9rem; }
    .composer .row2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .composer .note { background:#fff8e1; color:#6b4e00; border-radius:6px; padding:6px 10px; font-size:.85rem; margin:8px 0; }
</style>
<div class="card composer" id="composer"
     data-preview-url="{{ route('composer.preview') }}"
     data-upload-url="{{ route('composer.upload') }}"
     data-upload-limit="{{ $uploadLimit }}">
    @if ($errors->has('composer') || $errors->has('images.*') || $errors->has('audio') || $errors->has('files.*'))
        <div class="alert err">{{ $errors->first('composer') ?: ($errors->first('images.*') ?: ($errors->first('audio') ?: $errors->first('files.*'))) }}</div>
    @endif
    <div class="tabs" role="tablist">
        <button type="button" data-mode="status" class="on">Post</button>
        <button type="button" data-mode="article">Article</button>
    </div>
    <form method="post" action="{{ route('composer.store') }}" enctype="multipart/form-data" id="composer-form">
        @csrf
        <input type="hidden" name="mode" value="status">
        <div class="mode-status">
            <textarea name="body" rows="3" dir="auto" placeholder="What's on your mind? You can paste text, a link, pictures or a whole Facebook post.">{{ old('body') }}</textarea>
        </div>
        <div class="mode-article" hidden>
            <input type="text" name="title" value="{{ old('title') }}" placeholder="Article title" dir="auto" style="font-size:1.2rem;font-weight:700;margin-bottom:8px">
            <div class="toolbar">
                <button type="button" data-cmd="bold" title="Bold"><b>B</b></button>
                <button type="button" data-cmd="italic" title="Italic"><i>I</i></button>
                <button type="button" data-cmd="underline" title="Underline"><u>U</u></button>
                <button type="button" data-cmd="strikeThrough" title="Strike through"><s>S</s></button>
                <button type="button" data-block="h2" title="Heading">H2</button>
                <button type="button" data-block="h3" title="Smaller heading">H3</button>
                <button type="button" data-block="blockquote" title="Quote">❝</button>
                <button type="button" data-block="p" title="Normal text">¶</button>
                <button type="button" data-cmd="insertUnorderedList" title="Bulleted list">• List</button>
                <button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
                <button type="button" data-action="link" title="Add a link">🔗 Link</button>
                <button type="button" data-action="image" title="Add a picture">🖼 Picture</button>
                <button type="button" data-action="embed" title="Add a video or audio player">▶ Video / audio</button>
                <button type="button" data-cmd="insertHorizontalRule" title="Divider">―</button>
                <button type="button" data-cmd="removeFormat" title="Clear formatting">✕ Format</button>
            </div>
            <div class="editor" contenteditable="true" dir="auto" data-placeholder="Write your article. Paste text, pictures and links, or use the buttons above."></div>
            <input type="hidden" name="html">
            <input type="file" accept="image/*" hidden id="c-inline-image">
        </div>

        <div class="link-box" hidden></div>
        <input type="hidden" name="link_url" value="{{ old('link_url') }}">
        <input type="hidden" name="source_url" value="{{ old('source_url') }}">
        <div class="fb-note note" hidden></div>
        <div class="thumbs"></div>
        <div class="remote-inputs"></div>
        <div class="audio-box" hidden style="position:relative">
            <div class="audio-row"><div class="meta audio-name"></div><audio class="audio" controls></audio></div>
            <button type="button" class="x" data-remove-audio title="Remove">×</button>
        </div>
        <ul class="file-list"></ul>

        <input type="file" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden id="c-images">
        <input type="file" name="audio" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.flac,.webm" hidden id="c-audio">
        <input type="file" name="files[]" accept="{{ \App\Support\Uploads::acceptedFileExtensions() }}" multiple hidden id="c-files">

        <details class="more">
            <summary>Category, hashtags and more</summary>
            <div class="row2">
                <div><label>Category</label><input type="text" name="category" list="c-categories" value="{{ old('category') }}" placeholder="Leave empty to sort later"></div>
                <div><label>Hashtags</label><input type="text" name="hashtags" value="{{ old('hashtags') }}" placeholder="#travel #food"></div>
            </div>
            <datalist id="c-categories">@foreach (\App\Models\Category::orderBy('name')->pluck('name') as $cat)<option value="{{ $cat }}">@endforeach</datalist>
            <label class="check"><input type="checkbox" name="allow_comments" value="1" checked> Allow comments</label>
            <label class="check"><input type="checkbox" name="status" value="draft"> Save as a draft</label>
        </details>

        <div class="actions">
            <button type="button" class="pick" data-pick="c-images">🖼 Photos</button>
            <button type="button" class="pick" data-pick="c-audio">🎵 Audio</button>
            <button type="button" class="pick" id="c-record">🎙 Record</button>
            <button type="button" class="pick" data-pick="c-files">📎 Files</button>
            <button class="btn" type="submit">Post</button>
        </div>
        <p class="meta c-limit" style="margin:6px 0 0">Up to 10 pictures, one audio file and 10 documents (PDF, Word, Excel, PowerPoint, text). @if ($uploadLimit) This server takes up to {{ round($uploadLimit / 1048576) }} MB per post. @endif</p>
    </form>
</div>
@push('scripts')
<script src="{{ asset('js/composer.js') }}?v={{ config('app.version') }}" defer></script>
@endpush
