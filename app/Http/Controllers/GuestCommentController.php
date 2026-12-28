<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\SocialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Comments from visitors who are not signed in, through the form under a post.
 * They follow the same rules as comments from visitors' AI assistants: a name is
 * optional (Anonymous) unless the owner asks for an email, which is confirmed by a link.
 */
class GuestCommentController extends Controller
{
    public function store(Request $request, Post $post, SocialService $social): RedirectResponse
    {
        abort_unless($post->isPublished(), 404);

        $data = $request->validate([
            'body' => 'required|string|min:1|max:5000',
            'name' => 'nullable|string|max:60',
            'email' => 'nullable|email:rfc|max:191',
            'reply_to' => 'nullable|integer',
        ], [], ['body' => 'comment']);

        // Spam trap: people never see this field. Bots get the usual answer and nothing is saved.
        if (filled($request->input('ob_trap_c4'))) {
            return redirect($post->url().'#comments')->with('status', __('Thanks. Your comment is waiting for the site owner to approve it.'));
        }

        $result = $social->addVisitorComment($post, [
            'body' => $data['body'],
            'name' => $data['name'] ?? '',
            'email' => $data['email'] ?? null,
            'reply_to_comment_id' => $data['reply_to'] ?? null,
            'web' => true,
        ]);

        return $result['ok']
            ? redirect($post->url().'#comments')->with('status', $result['message'])
            : back()->withInput()->withErrors(['body' => $result['message']]);
    }
}
