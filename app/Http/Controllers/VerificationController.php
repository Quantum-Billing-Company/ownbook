<?php

namespace App\Http\Controllers;

use App\Models\Verification;
use App\Support\SocialService;
use Illuminate\View\View;

class VerificationController extends Controller
{
    /**
     * Show a confirm button. Email scanners open links automatically, so the
     * verification only happens on the POST.
     */
    public function show(string $token): View
    {
        $verification = Verification::findByToken($token)?->load(['visitor', 'comment.post']);

        return view('site.verify', [
            'token' => $token,
            'verification' => $verification,
            'valid' => $verification?->isUsable() ?? false,
        ]);
    }

    public function confirm(string $token, SocialService $social): View
    {
        $verification = Verification::findByToken($token);

        if (! $verification || ! $verification->isUsable()) {
            return view('site.verify', ['token' => $token, 'verification' => $verification, 'valid' => false]);
        }

        $result = $social->completeVerification($verification);

        return view('site.verified', $result);
    }
}
