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
#[Description('Read or change the site settings: title, description, the owner\'s display name, whether comments and likes are on, whether anonymous comments are allowed, comment moderation rules, the order of the sidebar sections, whether people can sign up as members, and whether Mastodon and other fediverse apps can follow the site. Pass only the settings to change; call with no arguments to read them.')]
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
            'owner_name' => 'nullable|string|min:2|max:60',
            'site_locale' => 'nullable|string|in:'.implode(',', array_keys(\App\Support\Locales::ALL)),
            'text_direction' => 'nullable|in:auto,rtl,ltr',
            'show_get_site_box' => 'nullable|boolean',
            'show_source_link' => 'nullable|boolean',
            'sidebar_order' => 'nullable|array',
            'sidebar_order.*' => 'string|in:'.implode(',', array_keys(Setting::SIDEBAR)),
            'site_font' => 'nullable|in:'.implode(',', array_keys(\App\Support\Fonts::ALL)),
            'font_size' => 'nullable|integer|in:'.implode(',', \App\Support\Fonts::SIZES),
            'line_height' => 'nullable|in:'.implode(',', \App\Support\Fonts::LINE_HEIGHTS),
            'fediverse_enabled' => 'nullable|boolean',
            'fediverse_username' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,30}$/'],
        ]);

        $changed = [];
        foreach (array_merge(['site_title', 'site_description'], Setting::EDITABLE_FLAGS) as $key) {
            if ($request->get($key) !== null) {
                Setting::put($key, $data[$key]);
                $changed[] = $key;
            }
        }

        foreach (['site_locale', 'text_direction', 'site_font', 'font_size', 'line_height'] as $key) {
            if (filled($data[$key] ?? null)) {
                Setting::put($key, $data[$key]);
                $changed[] = $key;
            }
        }

        if (isset($data['sidebar_order'])) {
            Setting::putSidebarOrder($data['sidebar_order']);
            $changed[] = 'sidebar_order';
        }

        if ($request->get('fediverse_enabled') !== null) {
            Setting::put('activitypub_enabled', $data['fediverse_enabled']);
            $changed[] = 'fediverse_enabled';
        }
        if (filled($data['fediverse_username'] ?? null)) {
            Setting::put('activitypub_username', $data['fediverse_username']);
            $changed[] = 'fediverse_username';
        }

        if (filled($data['owner_name'] ?? null)) {
            $owner = \App\Models\User::where('is_owner', true)->orderBy('id')->first();
            $owner?->forceFill(['name' => trim(preg_replace('/\s+/u', ' ', $data['owner_name']))])->save();
            $changed[] = 'owner_name';
        }

        return $this->result([
            'ok' => true,
            'changed' => $changed,
            'owner_name' => \App\Models\User::where('is_owner', true)->orderBy('id')->value('name'),
            'settings' => ['sidebar_order' => Setting::sidebarOrder()] + Setting::publicValues(),
            'fediverse_handle' => \App\Support\ActivityPub\Federation::enabled() ? \App\Support\ActivityPub\Federation::handle() : null,
            'fediverse_followers' => \App\Models\Follower::count(),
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
            'require_email_for_comments' => $schema->boolean()->description('Refuse anonymous comments: every comment needs an email address, confirmed by a link. false allows anonymous comments, on the website and through assistants.'),
            'registration_enabled' => $schema->boolean()->description('Let people join with their name and email, confirmed by an email link; they then choose a password and two-factor sign-in. Members can comment and like on the website.'),
            'owner_name' => $schema->string()->description('The owner\'s display name, shown on posts and comments.'),
            'site_locale' => $schema->string()->enum(array_keys(\App\Support\Locales::ALL))->description('The site\'s default language: en, ar (Arabic), zh (Chinese, Simplified), hi, es, fr, bn, pt, ru, ur (Urdu), id (Indonesian), fil (Filipino). Visitors can still pick another.'),
            'text_direction' => $schema->string()->enum(['auto', 'rtl', 'ltr'])->description('auto follows the language (right to left for Arabic and Urdu).'),
            'show_get_site_box' => $schema->boolean()->description('Show the "Want a site like this? Get it here for free." box in the sidebar.'),
            'show_source_link' => $schema->boolean()->description('Show a link to the original post (for example on Facebook) under posts that were copied from somewhere. On by default.'),
            'sidebar_order' => $schema->array()->items($schema->string()->enum(array_keys(Setting::SIDEBAR)))->description('Sidebar sections from top to bottom. Sections left out come after the ones given, in their current order. An empty list goes back to the default order.'),
            'site_font' => $schema->string()->enum(array_keys(\App\Support\Fonts::ALL))->description('The site\'s font: zain (default), cairo, noto-kufi-arabic, or system (the device\'s own font).'),
            'font_size' => $schema->integer()->enum(\App\Support\Fonts::SIZES)->description('Base text size in pixels (default 16).'),
            'line_height' => $schema->string()->enum(\App\Support\Fonts::LINE_HEIGHTS)->description('Space between lines of text: 1, 1.5 (default), 2, 2.5, 3 or 4.'),
            'fediverse_enabled' => $schema->boolean()->description('Let people on Mastodon, Threads and other fediverse apps follow the site and get new posts (ActivityPub). On by default.'),
            'fediverse_username' => $schema->string()->description('The name in the site\'s fediverse address @name@site: small letters a-z, numbers and _ (1 to 30).'),
        ];
    }
}
