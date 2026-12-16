<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Setting;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('site_settings')]
#[Description('Read or change the site settings: title, description, whether comments and likes are on, and comment moderation rules, and whether people can sign up as members. Pass only the settings to change; call with no arguments to read them.')]
class Settings extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'site_title' => 'nullable|string|max:120',
            'site_description' => 'nullable|string|max:500',
            'comments_enabled' => 'nullable|boolean',
            'likes_enabled' => 'nullable|boolean',
            'moderate_unverified' => 'nullable|boolean',
            'moderate_all' => 'nullable|boolean',
            'require_email_for_comments' => 'nullable|boolean',
            'registration_enabled' => 'nullable|boolean',
        ]);

        $changed = [];
        foreach (array_merge(['site_title', 'site_description'], Setting::EDITABLE_FLAGS) as $key) {
            if ($request->get($key) !== null) {
                Setting::put($key, $data[$key]);
                $changed[] = $key;
            }
        }

        return $this->result([
            'ok' => true,
            'changed' => $changed,
            'settings' => Setting::publicValues(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_title' => $schema->string()->max(120),
            'site_description' => $schema->string()->max(500),
            'comments_enabled' => $schema->boolean()->description('Allow visitors to comment.'),
            'likes_enabled' => $schema->boolean()->description('Allow visitors to like.'),
            'moderate_unverified' => $schema->boolean()->description('Hold comments without a confirmed email for approval.'),
            'moderate_all' => $schema->boolean()->description('Hold every visitor comment for approval.'),
            'require_email_for_comments' => $schema->boolean()->description('Refuse anonymous comments.'),
            'registration_enabled' => $schema->boolean()->description('Let people sign up as members (email confirmation and two-factor sign-in). Members can comment and like on the website.'),
        ];
    }
}
