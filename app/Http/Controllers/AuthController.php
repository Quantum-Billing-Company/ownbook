<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign-in with a password and then a code from an authenticator app.
 * Two-factor sign-in is required for everyone; it is set up on the first sign-in.
 */
class AuthController extends Controller
{
    protected const PENDING_MINUTES = 10;

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', strtolower(trim($data['email'])))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('The email or password is not right.')]);
        }

        if ($user->is_blocked) {
            throw ValidationException::withMessages(['email' => __('This account has been switched off by the site owner.')]);
        }

        if (! $user->is_owner && ! $user->email_verified_at) {
            throw ValidationException::withMessages(['email' => __('Please open the link in the sign-up email first.')]);
        }

        $request->session()->put('login.pending', [
            'id' => $user->id,
            'remember' => $request->boolean('remember'),
            'at' => now()->timestamp,
        ]);

        return redirect()->route($user->hasTwoFactor() ? 'two-factor.challenge' : 'two-factor.setup');
    }

    protected function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('login.pending');

        if (! $pending || now()->timestamp - $pending['at'] > self::PENDING_MINUTES * 60) {
            $request->session()->forget(['login.pending', 'login.secret']);

            return null;
        }

        $user = User::find($pending['id']);

        return $user && ! $user->is_blocked ? $user : null;
    }

    public function showChallenge(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user || ! $user->hasTwoFactor()) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }

        return view('auth.two-factor-challenge');
    }

    public function challenge(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user || ! $user->hasTwoFactor()) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }

        $data = $request->validate(['code' => 'nullable|string|max:20', 'recovery_code' => 'nullable|string|max:40']);
        $limitKey = '2fa:'.$user->id;

        if (RateLimiter::tooManyAttempts($limitKey, 6)) {
            throw ValidationException::withMessages(['code' => __('Too many tries. Wait a few minutes and sign in again.')]);
        }

        if (! empty($data['recovery_code'])) {
            if (! $user->useRecoveryCode($data['recovery_code'])) {
                RateLimiter::hit($limitKey, 300);
                throw ValidationException::withMessages(['recovery_code' => __('That recovery code is not right or was already used.')]);
            }
            $left = count($user->two_factor_recovery_codes ?? []);

            return $this->complete($request, $user)->with('status', __('Signed in with a recovery code. You have :count left; you can make new ones on your account page.', ['count' => $left]));
        }

        $step = Totp::verify((string) $user->two_factor_secret, (string) ($data['code'] ?? ''), $user->two_factor_last_step);
        if ($step === null) {
            RateLimiter::hit($limitKey, 300);
            throw ValidationException::withMessages(['code' => __('That code is not right. Use the newest code from your app.')]);
        }

        RateLimiter::clear($limitKey);
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return $this->complete($request, $user);
    }

    public function showSetup(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }
        if ($user->hasTwoFactor()) {
            return redirect()->route('two-factor.challenge');
        }

        $secret = $request->session()->get('login.secret') ?: Totp::generateSecret();
        $request->session()->put('login.secret', $secret);
        $uri = Totp::uri($secret, $user->email, (string) \App\Models\Setting::get('site_title'));

        return view('auth.two-factor-setup', [
            'qr' => Totp::qrSvg($uri),
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'isOwner' => $user->is_owner,
        ]);
    }

    public function setup(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        $secret = $request->session()->get('login.secret');
        if (! $user || ! $secret || $user->hasTwoFactor()) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }

        $data = $request->validate(['code' => 'required|string|max:20']);
        $step = Totp::verify($secret, $data['code']);

        if ($step === null) {
            throw ValidationException::withMessages(['code' => __('That code is not right. Check the time on your phone and try the newest code.')]);
        }

        $codes = Totp::recoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        $request->session()->forget('login.secret');
        $this->complete($request, $user);

        return redirect()->route('account.recovery')->with('recovery_codes', $codes);
    }

    protected function complete(Request $request, User $user): RedirectResponse
    {
        $remember = (bool) ($request->session()->get('login.pending')['remember'] ?? false);
        $request->session()->forget(['login.pending', 'login.secret']);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended($user->is_owner ? route('dashboard') : route('home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
