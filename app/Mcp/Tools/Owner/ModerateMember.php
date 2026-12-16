<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\User;
use App\Support\Members;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('moderate_member')]
#[Description('Block or unblock a member, make them set up two-factor sign-in again (if they lost their phone), or delete their account. Confirm with the owner before deleting.')]
#[IsDestructive]
class ModerateMember extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => 'required|integer',
            'action' => 'required|in:block,unblock,reset_two_factor,delete',
        ]);

        $user = User::where('is_owner', false)->find($data['id']);
        if (! $user) {
            return $this->failure('Member not found.');
        }

        return $this->result(['ok' => true, 'message' => Members::moderate($user, $data['action'])]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Member id from list_members.')->required(),
            'action' => $schema->string()->enum(['block', 'unblock', 'reset_two_factor', 'delete'])->required(),
        ];
    }
}
