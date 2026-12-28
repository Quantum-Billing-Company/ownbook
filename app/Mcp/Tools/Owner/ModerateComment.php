<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Comment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('moderate_comment')]
#[Description('Approve, reject, mark as spam or delete a comment. "block_author" also stops that visitor from commenting again.')]
class ModerateComment extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => 'required|integer',
            'action' => 'required|in:approve,reject,spam,delete,block_author',
        ]);

        $comment = Comment::with('visitor')->find($data['id']);
        if (! $comment) {
            return $this->failure('Comment not found.');
        }

        switch ($data['action']) {
            case 'approve':
                $comment->update(['status' => Comment::APPROVED]);
                break;
            case 'reject':
                $comment->update(['status' => Comment::REJECTED]);
                break;
            case 'spam':
                $comment->update(['status' => Comment::SPAM]);
                break;
            case 'delete':
                $comment->deleteWithReplies();

                return $this->result(['ok' => true, 'message' => 'Comment deleted.']);
            case 'block_author':
                if (! $comment->visitor) {
                    $comment->update(['status' => Comment::SPAM]);

                    return $this->result(['ok' => true, 'message' => 'This comment had no email or phone, so it was marked as spam instead.']);
                }
                $comment->visitor->update(['is_blocked' => true]);
                $comment->visitor->comments()->whereIn('status', [Comment::PENDING, Comment::UNVERIFIED])->update(['status' => Comment::SPAM]);
                $comment->update(['status' => Comment::SPAM]);
                $comment->post?->recountComments();
                break;
        }

        return $this->result(['ok' => true, 'comment' => $comment->fresh('visitor')->toSummary(true)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Comment id.')->required(),
            'action' => $schema->string()->enum(['approve', 'reject', 'spam', 'delete', 'block_author'])->required(),
        ];
    }
}
