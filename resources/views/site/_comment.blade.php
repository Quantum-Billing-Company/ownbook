<div class="comment" id="comment-{{ $comment->id }}" dir="auto">
    @if ($comment->avatarUrl())<img class="avatar sm" src="{{ $comment->avatarUrl() }}" alt="">@else<div class="avatar sm {{ $comment->isByOwner() ? 'owner' : '' }}">{{ mb_strtoupper(mb_substr($comment->author_name, 0, 1)) }}</div>@endif
    <div style="flex:1">
        <div class="bubble">
            <div class="name">{{ $comment->author_name }}
                @if ($comment->isByOwner())<span class="badge owner">{{ __('Owner') }}</span>
                @elseif ($comment->isVerifiedVisitor())<span class="badge verified">✓ {{ '@'.$comment->visitor->username }}</span>@endif
            </div>
            <div>{!! nl2br(e($comment->body)) !!}</div>
        </div>
        <div class="meta" style="padding-inline-start:12px">{{ $comment->created_at->diffForHumans() }}@if ($comment->likes_count) · 👍 {{ $comment->likes_count }}@endif
            @if ($comment->canBeDeletedBy(auth()->user()))
                · <form class="delete-form" method="post" action="{{ route('comment.delete', $comment) }}" onsubmit="return confirm(@js($comment->parent_id ? __('Delete this comment?') : __('Delete this comment and its replies?')))" style="display:inline">@csrf @method('DELETE')<button type="submit" class="link-danger">{{ __('Delete') }}</button></form>
            @endif
        </div>
        @if (($canComment ?? false) && ! $comment->parent_id)
            <details style="padding-inline-start:12px"><summary class="meta" style="cursor:pointer">{{ __('Reply') }}</summary>
                <form method="post" action="{{ route('post.comment', $comment->post_id) }}">
                    @csrf
                    <input type="hidden" name="reply_to" value="{{ $comment->id }}">
                    <textarea name="body" rows="2" required maxlength="5000" dir="auto"></textarea>
                    <button class="btn small" type="submit" style="margin-top:4px">{{ __('Reply') }}</button>
                </form>
            </details>
        @endif
        @if ($comment->relationLoaded('approvedReplies') && $comment->approvedReplies->isNotEmpty())
            <div class="replies">
                @foreach ($comment->approvedReplies as $reply)
                    @include('site._comment', ['comment' => $reply, 'canComment' => $canComment ?? false])
                @endforeach
            </div>
        @endif
    </div>
</div>
