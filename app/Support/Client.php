<?php

namespace App\Support;

use Illuminate\Support\Str;

class Client
{
    public static function ipHash(?string $ip = null): string
    {
        return hash_hmac('sha256', (string) ($ip ?? request()->ip()), (string) config('app.key'));
    }

    /**
     * Best effort name of the AI client that sent the request (from the User-Agent).
     */
    public static function name(): ?string
    {
        $agent = (string) request()->userAgent();

        foreach (['Claude' => 'claude', 'ChatGPT' => 'openai', 'Grok' => 'grok', 'Gemini' => 'gemini', 'Cursor' => 'cursor'] as $label => $needle) {
            if (Str::contains(Str::lower($agent), $needle)) {
                return $label;
            }
        }

        return $agent !== '' ? Str::limit($agent, 120, '') : null;
    }
}
