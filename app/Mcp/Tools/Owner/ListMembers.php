<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\User;
use App\Support\Members;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('list_members')]
#[Description('List people who signed up as members, newest first, with whether they confirmed their email, set up two-factor sign-in or are blocked.')]
#[IsReadOnly]
class ListMembers extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['search' => 'nullable|string|max:100', 'limit' => 'nullable|integer|min:1|max:200']);

        $members = User::where('is_owner', false)->with('visitor')
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$s.'%')->orWhere('email', 'like', '%'.$s.'%')))
            ->latest('id')->limit($data['limit'] ?? 50)->get();

        return $this->result([
            'total' => User::where('is_owner', false)->count(),
            'members' => $members->map(fn (User $u) => Members::summary($u))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a name or email.'),
            'limit' => $schema->integer()->description('Default 50.'),
        ];
    }
}
