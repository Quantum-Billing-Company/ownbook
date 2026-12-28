<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Support\MemberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function show(): View
    {
        abort_unless(Setting::get('registration_enabled'), 404);

        return view('auth.register');
    }

    public function store(Request $request, MemberService $members): RedirectResponse
    {
        abort_unless(Setting::get('registration_enabled'), 404);

        $data = $request->validate([
            'name' => 'required|string|min:2|max:60',
            'email' => 'required|email:rfc|max:191',
        ]);

        // Spam trap: people never see this field, so only bots fill it. They get the
        // usual answer and no email, and nobody is shown an error about a hidden field.
        if (filled($request->input('ob_trap_x7'))) {
            $email = strtolower(trim($data['email']));

            return redirect()->route('register')->with('status', __('If :email can be used, a link to finish signing up is on its way. It works for 2 days.', ['email' => $email]));
        }

        $result = $members->register($data['name'], $data['email']);

        return $result['ok']
            ? redirect()->route('register')->with('status', $result['message'])
            : back()->withInput()->withErrors(['email' => $result['message']]);
    }

    public function showFinish(Request $request, User $user): View|RedirectResponse
    {
        if ($user->email_verified_at || $user->is_owner) {
            return redirect()->route('login')->with('status', __('This account is ready. Please sign in.'));
        }

        return view('auth.set-password', ['user' => $user, 'action' => $request->fullUrl()]);
    }

    public function finish(Request $request, User $user, MemberService $members): RedirectResponse
    {
        if ($user->email_verified_at || $user->is_owner) {
            return redirect()->route('login')->with('status', __('This account is ready. Please sign in.'));
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);

        $members->finish($user, $data['password']);

        return redirect()->route('login')->with('status', __('Your email is confirmed. Sign in now; you will set up two-factor sign-in with an authenticator app.'));
    }
}
