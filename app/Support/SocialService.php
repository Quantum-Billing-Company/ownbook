<?php

namespace App\Support;

use App\Mail\VerifyVisitorMail;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Models\Verification;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class SocialService
{
    /**
     * Thrown-free result object: ['ok' => bool, 'message' => string, ...extra].
     */
    protected function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    public function ownerUsernames(): array
    {
        return User::where('is_owner', true)->pluck('name')->map(fn ($n) => \App\Support\Slug::make($n))->filter()->all();
    }

    /**
     * Is this display name reserved by someone else (a verified visitor or the owner)?
     */
    public function nameIsReserved(string $name, ?Visitor $except = null): bool
    {
        $slug = \App\Support\Slug::make($name);

        if ($slug === '') {
            return false;
        }

        if (in_array($slug, $this->ownerUsernames(), true) || in_array($slug, ['owner', 'admin', 'administrator'], true)) {
            return true;
        }

        return Visitor::where('username', $slug)
            ->whereNotNull('verified_at')
            ->when($except, fn ($q) => $q->where('id', '!=', $except->id))
            ->exists();
    }

    /**
     * Add a comment (or reply) on behalf of a visitor's AI assistant.
     */
    public function addVisitorComment(Post $post, array $input): array
    {
        $settings = Setting::all_values();

        if (! $settings['comments_enabled']) {
            return $this->fail(__('Comments are turned off on this site.'));
        }

        if (! $post->isPublished() || ! $post->allow_comments) {
            return $this->fail(__('Comments are closed for this post.'));
        }

        $ipHash = Client::ipHash();

        if (RateLimiter::tooManyAttempts('comment:'.$ipHash, 5)) {
            return $this->fail(__('Too many comments from this connection. Please try again in a few minutes.'));
        }

        $parent = null;
        if (! empty($input['reply_to_comment_id'])) {
            $parent = Comment::where('post_id', $post->id)->where('status', Comment::APPROVED)->find($input['reply_to_comment_id']);
            if (! $parent) {
                return $this->fail(__('The comment you are replying to was not found on this post.'));
            }
        }

        $body = trim((string) ($input['body'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        $email = isset($input['email']) && $input['email'] !== '' ? Str::lower(trim((string) $input['email'])) : null;
        $phone = isset($input['phone']) && $input['phone'] !== '' ? trim((string) $input['phone']) : null;
        $key = $input['visitor_key'] ?? null;
        // Comments from the website's own form (signed out) get messages for the person, not an assistant.
        $web = ! empty($input['web']);

        $visitor = null;
        $status = null;
        $sendVerification = false;
        $message = '';

        if (($input['member'] ?? null) instanceof Visitor || (is_string($key) && $key !== '')) {
            $visitor = ($input['member'] ?? null) instanceof Visitor ? $input['member'] : Visitor::findByKey($key);
            if (! $visitor || ! $visitor->isVerified()) {
                return $this->fail(__('That visitor_key was not recognised. Comment without it, or with an email address to verify again.'));
            }
            if ($visitor->is_blocked) {
                return $this->fail(__('This visitor is not allowed to comment here.'));
            }
            $name = $visitor->publicName();
            $status = $settings['moderate_all'] ? Comment::PENDING : Comment::APPROVED;
            $message = $status === Comment::APPROVED
                ? __('Your comment is published as a verified visitor.')
                : __('Your comment was received and is waiting for the site owner to approve it.');
        } else {
            if ($settings['require_email_for_comments'] && ! $email) {
                return $this->fail($web
                    ? __('This site asks for an email address with every comment. Please add yours; we send a link to confirm it.')
                    : 'This site asks for an email address with every comment. Ask the user for their email and try again.');
            }

            $name = $name !== '' ? Str::limit($name, 60, '') : 'Anonymous';

            if ($name !== 'Anonymous' && $this->nameIsReserved($name, $email ? Visitor::where('email', $email)->first() : null)) {
                return $this->fail($web
                    ? __('The name ":name" is reserved on this site. Please choose another name, or sign in if it is yours.', ['name' => $name])
                    : "The name \"{$name}\" is reserved on this site. If it belongs to the user, pass their visitor_key; otherwise use a different name.");
            }

            if ($email) {
                $visitor = Visitor::firstOrCreate(['email' => $email], ['display_name' => $name, 'phone' => $phone]);
                if ($visitor->is_blocked) {
                    return $this->fail(__('This visitor is not allowed to comment here.'));
                }
                if ($phone && ! $visitor->phone) {
                    $visitor->forceFill(['phone' => $phone])->save();
                }
                $status = Comment::UNVERIFIED;
                $sendVerification = true;
            } else {
                if ($phone) {
                    $visitor = Visitor::firstOrCreate(['phone' => $phone, 'email' => null], ['display_name' => $name]);
                    if ($visitor->is_blocked) {
                        return $this->fail(__('This visitor is not allowed to comment here.'));
                    }
                }
                $status = ($settings['moderate_unverified'] || $settings['moderate_all']) ? Comment::PENDING : Comment::APPROVED;
                $message = $status === Comment::APPROVED
                    ? __('Your comment is published.')
                    : __('Your comment was received and is waiting for the site owner to approve it.');
            }
        }

        RateLimiter::hit('comment:'.$ipHash, 600);

        $comment = Comment::create([
            'post_id' => $post->id,
            'parent_id' => $parent?->id,
            'visitor_id' => $visitor?->id,
            'author_name' => $name,
            'body' => $body,
            'status' => $status,
            'ip_hash' => $ipHash,
            'client_name' => (($input['member'] ?? null) || $web) ? 'website' : Client::name(),
        ]);

        if ($sendVerification) {
            $sent = $this->sendVerification($visitor, $comment, $name);
            $message = $sent['ok'] && $web
                ? __('We emailed a link to :email. Your comment appears once you open it, and the name ":name" is kept for you.', ['email' => $visitor->email, 'name' => $name])
                : ($sent['ok']
                ? "We emailed a confirmation link to {$visitor->email}. The comment appears once the user clicks it. Clicking also reserves the name \"{$name}\" for them and shows a visitor key they can give you, so later comments publish straight away."
                : __('The comment was saved, but the confirmation email could not be sent: :reason The site owner can still approve it.', ['reason' => $sent['message']]));
            if (! $sent['ok']) {
                $comment->forceFill(['status' => Comment::PENDING])->save();
            }
        }

        return [
            'ok' => true,
            'message' => $message,
            'comment' => $comment->fresh(['visitor'])->toSummary() + ['status' => $comment->fresh()->status],
        ];
    }

    /**
     * Send a verification email. Limited to 3 per email per hour.
     */
    public function sendVerification(Visitor $visitor, ?Comment $comment, ?string $username): array
    {
        if (! $visitor->email) {
            return $this->fail(__('No email address was given.'));
        }

        $limitKey = 'verify-mail:'.sha1($visitor->email);

        if (RateLimiter::tooManyAttempts($limitKey, 3)) {
            return $this->fail(__('Too many confirmation emails were sent to this address in the last hour.'));
        }

        RateLimiter::hit($limitKey, 3600);

        [, $token] = Verification::issue($visitor, $comment, $username);

        try {
            Mail::to($visitor->email)->locale(Locales::forMail())->send(new VerifyVisitorMail(
                url: route('verify.show', $token),
                siteTitle: Setting::get('site_title'),
                name: $username ?: $visitor->publicName(),
                commentExcerpt: $comment ? Str::limit($comment->body, 200) : null,
            ));
        } catch (Throwable $e) {
            report($e);

            return $this->fail(__('the mail server refused the message'));
        }

        return ['ok' => true, 'message' => __('sent')];
    }

    /**
     * Complete a verification link. Returns details for the landing page.
     */
    public function completeVerification(Verification $verification): array
    {
        return DB::transaction(function () use ($verification) {
            $visitor = $verification->visitor;
            $notes = [];

            $visitor->verified_at ??= now();

            $requested = $verification->requested_username;
            if ($requested) {
                $slug = \App\Support\Slug::make($requested);
                if (! $visitor->username) {
                    if ($slug !== '' && ! $this->nameIsReserved($requested, $visitor)) {
                        $visitor->username = $slug;
                        $visitor->display_name = Str::limit($requested, 60, '');
                    } else {
                        $notes[] = "The name \"{$requested}\" is already taken, so it was not reserved for you.";
                    }
                } elseif ($slug === $visitor->username) {
                    $visitor->display_name = Str::limit($requested, 60, '');
                }
            }

            $visitor->save();
            $key = $visitor->issueKey();

            $commentStatus = null;
            if ($verification->comment && $verification->comment->status === Comment::UNVERIFIED) {
                $comment = $verification->comment;
                $comment->author_name = $visitor->publicName();
                $comment->status = Setting::get('moderate_all') ? Comment::PENDING : Comment::APPROVED;
                $comment->save();
                $commentStatus = $comment->status;
            }

            $verification->forceFill(['used_at' => now()])->save();

            return [
                'visitor' => $visitor,
                'key' => $key,
                'comment' => $verification->comment,
                'comment_status' => $commentStatus,
                'notes' => $notes,
            ];
        });
    }

    /**
     * Like or unlike a post or comment. A like is the Like reaction; unliking removes any
     * reaction.
     */
    public function toggleLike(Model $likeable, bool $like, ?string $visitorKey, ?Visitor $member = null, ?string $fingerprint = null): array
    {
        return $this->react($likeable, $like ? 'like' : null, $visitorKey, $member, $fingerprint);
    }

    /**
     * Set or remove one person's reaction on a post (Like, Love, Care, Haha, Wow, Sad,
     * Angry) or like on a comment. $reaction null removes it. One reaction per person:
     * a new one replaces the old.
     */
    public function react(Model $item, ?string $reaction, ?string $visitorKey, ?Visitor $member = null, ?string $fingerprint = null): array
    {
        if (! Setting::get('likes_enabled')) {
            return $this->fail(__('Likes are turned off on this site.'));
        }
        if ($reaction !== null && ! Reactions::valid($reaction)) {
            return $this->fail(__('Unknown reaction. Use one of: :list.', ['list' => implode(', ', array_keys(Reactions::ALL))]));
        }
        $isPost = $item instanceof Post;
        if (! $isPost && $reaction !== null && $reaction !== 'like') {
            return $this->fail(__('Comments can only be liked.'));
        }

        $visitor = $member;
        if (! $visitor && is_string($visitorKey) && $visitorKey !== '') {
            $visitor = Visitor::findByKey($visitorKey);
            if (! $visitor) {
                return $this->fail(__('That visitor_key was not recognised.'));
            }
        }

        $ipHash = Client::ipHash();

        if (RateLimiter::tooManyAttempts('like:'.$ipHash, 60)) {
            return $this->fail(__('Too many likes from this connection. Please try again later.'));
        }
        RateLimiter::hit('like:'.$ipHash, 600);

        $fingerprint ??= $visitor ? 'v'.$visitor->id : $ipHash;

        $existing = Like::where('likeable_type', $item->getMorphClass())
            ->where('likeable_id', $item->getKey())
            ->where('fingerprint', $fingerprint)
            ->first();
        $before = $existing?->reaction;

        if ($reaction !== null && ! $existing) {
            Like::create([
                'likeable_type' => $item->getMorphClass(),
                'likeable_id' => $item->getKey(),
                'visitor_id' => $visitor?->id,
                'fingerprint' => $fingerprint,
                'reaction' => $reaction,
            ]);
        } elseif ($reaction !== null && $before !== $reaction) {
            $existing->forceFill(['reaction' => $reaction, 'visitor_id' => $visitor?->id ?? $existing->visitor_id])->save();
        } elseif ($reaction === null && $existing) {
            $existing->delete();
        }

        $counts = $this->countReactions($item);

        if ($reaction === null) {
            $message = $existing ? __('Reaction removed.') : __('There was no reaction to remove.');
        } elseif ($before === $reaction) {
            $message = $reaction === 'like' ? __('Already liked.') : __('You already reacted with :reaction.', ['reaction' => Reactions::label($reaction)]);
        } elseif ($before !== null) {
            $message = __('Reaction changed to :reaction.', ['reaction' => Reactions::label($reaction)]);
        } else {
            $message = $reaction === 'like' ? __('Liked.') : __('Reacted with :reaction.', ['reaction' => Reactions::label($reaction)]);
        }

        return array_filter([
            'ok' => true,
            'message' => $message,
            'reaction' => $reaction,
            'likes' => array_sum($counts),
            'reactions' => $isPost ? $counts : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * Recount an item's reactions and store the totals on it. Returns the counts, most
     * first.
     */
    public function countReactions(Model $item): array
    {
        $rows = Like::where('likeable_type', $item->getMorphClass())
            ->where('likeable_id', $item->getKey())
            ->selectRaw('reaction, count(*) as total')
            ->groupBy('reaction')
            ->pluck('total', 'reaction')
            ->all();
        $counts = Reactions::sorted($rows);

        $item->forceFill(['likes_count' => array_sum($counts)]);
        if ($item instanceof Post) {
            $item->forceFill(['reaction_counts' => $counts ?: null]);
        }
        $item->saveQuietly();

        return $counts;
    }
}
