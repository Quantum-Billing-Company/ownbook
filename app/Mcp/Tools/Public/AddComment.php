<?php

namespace App\Mcp\Tools\Public;

use App\Mcp\Tools\BaseTool;
use App\Models\Post;
use App\Support\SocialService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_comment')]
#[Description('Comment on a post, or reply to a comment, on the user\'s behalf. Only call this after the user has approved the exact text. Give the name the user wants shown. Add their email if they want their name confirmed and reserved; they get a confirmation link, and after clicking it they receive a visitor_key that you can pass on later comments so they publish straight away. A phone number can be stored but is not verified. Leave email and phone out to comment anonymously.')]
class AddComment extends BaseTool
{
    public function handle(Request $request, SocialService $social): Response
    {
        $data = $request->validate([
            'post' => 'required',
            'body' => 'required|string|min:1|max:5000',
            'name' => 'nullable|string|max:60',
            'email' => 'nullable|email:rfc|max:190',
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            'reply_to_comment_id' => 'nullable|integer',
            'visitor_key' => 'nullable|string|max:100',
        ]);

        $key = (string) $data['post'];
        $post = ctype_digit($key) ? Post::find((int) $key) : Post::where('slug', $key)->first();

        if (! $post || ! $post->isPublished()) {
            return $this->failure('Post not found.');
        }

        $result = $social->addVisitorComment($post, $data);

        return $result['ok'] ? $this->result($result) : $this->failure($result['message']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post' => $schema->string()->description('Post id or slug.')->required(),
            'body' => $schema->string()->max(5000)->description('The comment text the user approved.')->required(),
            'name' => $schema->string()->max(60)->description('Name to show. Leave empty for "Anonymous".'),
            'email' => $schema->string()->description('User\'s email, to confirm and reserve their name. Never shown publicly.'),
            'phone' => $schema->string()->description('Optional phone number. Stored for the site owner, not shown publicly and not verified.'),
            'reply_to_comment_id' => $schema->integer()->description('Id of the comment being replied to.'),
            'visitor_key' => $schema->string()->description('The user\'s visitor key from an earlier confirmation on this site (starts with vk_). Publishes under their reserved name.'),
        ];
    }
}
