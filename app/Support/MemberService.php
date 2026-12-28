<?php

namespace App\Support;

use App\Mail\AccountLinkMail;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Member accounts: sign-up by email link, then a password and two-factor sign-in in the browser.
 * The password is never typed into an AI assistant.
 */
class MemberService
{
    public function register(string $name, string $email, bool $viaAssistant = false): array
    {
        if (! Setting::get('registration_enabled')) {
            return ['ok' => false, 'message' => __('Sign-up is turned off on this site.')];
        }

        $name = Str::limit(trim(preg_replace('/\s+/u', ' ', $name)), 60, '');
        $email = Str::lower(trim($email));

        if (mb_strlen($name) < 2) {
            return ['ok' => false, 'message' => __('Please give a name of at least 2 letters.')];
        }

        $existing = User::where('email', $email)->first();
        $visitor = Visitor::where('email', $email)->first();

        if (! $existing && app(SocialService::class)->nameIsReserved($name, $visitor)) {
            return ['ok' => false, 'message' => __('The name ":name" is already taken on this site. Please choose another.', ['name' => $name])];
        }

        $sent = ['ok' => true, 'message' => __('If :email can be used, a link to finish signing up is on its way. It works for 2 days.', ['email' => $email])];

        if ($existing && ($existing->email_verified_at || $existing->is_owner)) {
            // Don't reveal who already has an account.
            return $sent;
        }

        $limit = 'register-mail:'.sha1($email);
        if (RateLimiter::tooManyAttempts($limit, 3)) {
            return ['ok' => false, 'message' => __('Too many sign-up emails were sent to this address. Please try again in an hour.')];
        }
        RateLimiter::hit($limit, 3600);

        $user = $existing ?: User::create([
            'name' => $name,
            'email' => $email,
            // Unusable until the member chooses a password from the email link.
            'password' => Hash::make(Str::random(64)),
            'is_owner' => false,
        ]);

        if ($existing) {
            $user->forceFill(['name' => $name])->save();
        }

        $url = URL::temporarySignedRoute('register.finish', now()->addDays(2), ['user' => $user->id]);

        try {
            Mail::to($email)->locale(Locales::forMail())->send(new AccountLinkMail($url, (string) Setting::get('site_title'), $name, $viaAssistant));
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => __('The sign-up email could not be sent. Please tell the site owner.')];
        }

        return $sent;
    }

    /**
     * Called when the member opens the link and chooses a password.
     */
    public function finish(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'email_verified_at' => now(),
        ])->save();

        $visitor = Visitor::firstOrCreate(['email' => $user->email], ['display_name' => $user->name]);
        $visitor->verified_at ??= now();
        if (! $visitor->username) {
            $slug = Slug::make($user->name);
            if ($slug !== '' && ! app(SocialService::class)->nameIsReserved($user->name, $visitor)) {
                $visitor->username = $slug;
                $visitor->display_name = $user->name;
            }
        }
        $visitor->save();

        $user->forceFill(['visitor_id' => $visitor->id])->save();
    }
}
