<?php

namespace App\Mcp\Tools\Owner;

use App\Mcp\Tools\BaseTool;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Support\SafeFetcher;
use App\Support\Uploads;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Throwable;

#[Name('update_profile')]
#[Description('Read or change the owner\'s profile shown in the sidebar (name, profile picture, About text, social links) and the site icon. Pass only what changes; call with no arguments to read it. about is Markdown (an empty string removes the About section). social_links replaces all links: keys facebook, x, instagram, linkedin, youtube, tiktok, github, whatsapp (a link or phone number), telegram, snapchat, threads, website; leave a key out to remove it.')]
class UpdateProfile extends BaseTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'name' => 'nullable|string|min:2|max:60',
            'about' => 'nullable|string|max:20000',
            'social_links' => 'nullable|array',
            'social_links.*' => 'nullable|string|max:300',
            'avatar_url' => 'nullable|url|max:2048',
            'avatar_base64' => 'nullable|string|max:15000000',
            'remove_avatar' => 'nullable|boolean',
            'site_icon_url' => 'nullable|url|max:2048',
            'remove_site_icon' => 'nullable|boolean',
        ]);

        $owner = User::owner();
        if (! $owner) {
            return $this->failure('There is no owner account.');
        }

        try {
            if (filled($data['name'] ?? null)) {
                $owner->forceFill(['name' => trim(preg_replace('/\s+/u', ' ', $data['name']))])->save();
            }
            if ($request->get('about') !== null) {
                Page::saveAbout($data['about'] ?? '');
            }
            if ($request->get('social_links') !== null) {
                Setting::putSocialLinks($data['social_links'] ?? []);
            }
            if (! empty($data['remove_avatar'])) {
                $owner->removeAvatar();
            } elseif (filled($data['avatar_base64'] ?? null)) {
                $owner->setAvatar(Uploads::decodeBase64($data['avatar_base64'], 'image'));
            } elseif (filled($data['avatar_url'] ?? null)) {
                $fetched = SafeFetcher::get($data['avatar_url'], Uploads::IMAGE_MAX, 'image/*');
                $owner->setAvatar($fetched['body']);
            }
            if (! empty($data['remove_site_icon'])) {
                Setting::putSiteIcon(null);
            } elseif (filled($data['site_icon_url'] ?? null)) {
                Setting::putSiteIcon(SafeFetcher::get($data['site_icon_url'], Uploads::IMAGE_MAX, 'image/*')['body']);
            }
        } catch (Throwable $e) {
            return $this->failure($e->getMessage());
        }

        $owner->refresh();
        $about = Page::about();

        return $this->result([
            'ok' => true,
            'name' => $owner->name,
            'avatar' => $owner->avatarUrl(),
            'about' => $about?->body,
            'about_url' => $about?->url(),
            'social_links' => Setting::socialLinks(),
            'site_icon' => Setting::siteIcon()[192],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The owner\'s display name.'),
            'about' => $schema->string()->description('About text in Markdown; an empty string removes it.'),
            'social_links' => $schema->object()->description('Network => link, for example {"instagram": "https://instagram.com/me", "whatsapp": "+966500000000"}.'),
            'avatar_url' => $schema->string()->description('Address of a picture to use as the profile picture.'),
            'avatar_base64' => $schema->string()->description('A picture as base64 or a data: URL, to use as the profile picture.'),
            'remove_avatar' => $schema->boolean()->description('Remove the profile picture.'),
            'site_icon_url' => $schema->string()->description('Address of a square picture to use as the site icon (browser tab and header).'),
            'remove_site_icon' => $schema->boolean()->description('Go back to the default Ownbook icon.'),
        ];
    }
}
