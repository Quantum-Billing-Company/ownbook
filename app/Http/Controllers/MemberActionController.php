<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Support\SocialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Comments and likes from the website by signed-in members and the owner.
 */
class MemberActionController extends Controller
{
    public function comment(Request $request, Post $post, SocialService $social): RedirectResponse
    {
        $data = $request->validate([
            'body' => 'required|string|min:1|max:5000',
            'reply_to' => 'nullable|integer',
        ]);

        $user = $request->user();
        abort_if($user->is_blocked, 403);

        if ($user->is_owner) {
            abort_unless($post->exists, 404);
            $parent = ! empty($data['reply_to']) ? Comment::where('post_id', $post->id)->find($data['reply_to']) : null;
            if ($parent && $parent->status === Comment::PENDING) {
                $parent->update(['status' => Comment::APPROVED]);
            }
            Comment::create([
                'post_id' => $post->id,
                'parent_id' => $parent?->id,
                'user_id' => $user->id,
                'author_name' => $user->name,
                'body' => trim($data['body']),
                'status' => Comment::APPROVED,
            ]);
            $post->recountComments();

            return redirect($post->url().'#comments')->with('status', __('Comment published.'));
        }

        $visitor = $user->visitor;
        if (! $visitor) {
            return back()->withErrors(['body' => __('Your member account is not ready yet. Please sign in again.')]);
        }

        $result = $social->addVisitorComment($post, [
            'body' => $data['body'],
            'reply_to_comment_id' => $data['reply_to'] ?? null,
            'member' => $visitor,
        ]);

        return $result['ok']
            ? redirect($post->url().'#comments')->with('status', $result['message'])
            : back()->withInput()->withErrors(['body' => $result['message']]);
    }

    public function deleteComment(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless($comment->canBeDeletedBy($request->user()), 403);

        $post = $comment->post;
        $comment->deleteWithReplies();

        return redirect($post->url().'#comments')->with('status', __('Comment deleted.'));
    }

    public function like(Request $request, Post $post, SocialService $social): RedirectResponse
    {
        abort_unless($post->isPublished(), 404);
        $user = $request->user();
        abort_if($user->is_blocked, 403);
        $visitor = $user->visitor;

        if (! $visitor && ! $user->is_owner) {
            return back()->withErrors(['like' => __('Your member account is not ready yet.')]);
        }

        $fingerprint = $user->is_owner ? 'u'.$user->id : 'v'.$visitor->id;
        $current = \App\Models\Like::where('likeable_type', $post->getMorphClass())->where('likeable_id', $post->id)->where('fingerprint', $fingerprint)->value('reaction');

        // A reaction from the picker sets it (the same one again removes it). The plain
        // Like button likes, or removes whatever reaction is there, as on Facebook.
        $picked = $request->input('reaction');
        if (\App\Support\Reactions::valid($picked)) {
            $reaction = $picked === $current ? null : $picked;
        } else {
            $reaction = $current ? null : 'like';
        }
        $result = $social->react($post, $reaction, null, $visitor, $fingerprint);

        // Back to the page they reacted on (feed or post), at the post.
        $previous = url()->previous();
        $back = parse_url($previous, PHP_URL_HOST) === $request->getHost() ? strtok($previous, '#') : $post->url();

        return redirect($back.'#post-'.$post->id)->with('status', $result['message']);
    }
}
