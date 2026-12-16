@extends('layouts.app', ['title' => $page->title])

@section('body')
<div class="layout">
    <main>
        <article class="card" dir="auto">
            <h1 style="margin-top:0">{{ $page->title }}</h1>
            <div class="post-body">{{ \App\Support\Markdown::render($page->body) }}</div>
        </article>
    </main>
    @include('site._sidebar')
</div>
@endsection
