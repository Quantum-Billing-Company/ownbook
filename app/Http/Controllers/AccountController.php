<?php

namespace App\Http\Controllers;

use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        return view('account.show', ['user' => $request->user()]);
    }

    public function updateName(Request $request, \App\Support\SocialService $social): RedirectResponse
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->validate(['name' => 'required|string|min:2|max:60'])['name']));
        $user = $request->user();

        if (mb_strlen($name) < 2) {
            throw ValidationException::withMessages(['name' => __('Please give a name of at least 2 letters.')]);
        }
        if (! $user->is_owner && $social->nameIsReserved($name, $user->visitor)) {
            throw ValidationException::withMessages(['name' => __('The name ":name" is already taken on this site. Please choose another.', ['name' => $name])]);
        }

        $user->forceFill(['name' => $name])->save();
        $user->visitor?->forceFill(['display_name' => $name])->save();

        return back()->with('status', __('Your name is now :name.', ['name' => $name]));
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $request->validate(['avatar' => 'required|file|max:10240'], ['avatar.max' => 'The picture can be up to 10 MB.']);

        try {
            $request->user()->setAvatar((string) file_get_contents($request->file('avatar')->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['avatar' => $e->getMessage()]);
        }

        return back()->with('status', __('Your profile picture is saved.'));
    }

    public function removeAvatar(Request $request): RedirectResponse
    {
        $request->user()->removeAvatar();

        return back()->with('status', __('Your profile picture is removed.'));
    }

    public function recovery(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        return $codes ? view('account.recovery', ['codes' => $codes]) : redirect()->route('account');
    }

    public function newRecoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|string']);

        if (! Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('The password is not right.')]);
        }

        $codes = Totp::recoveryCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('account.recovery')->with('recovery_codes', $codes);
    }
}
