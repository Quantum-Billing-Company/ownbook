<?php

namespace App\Mcp\Tools\Public;

use App\Mcp\Tools\BaseTool;
use App\Support\MemberService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('register_account')]
#[Description('Start a member account for the user on this site, if the site allows sign-up. Only do this when the user asks. The site emails them a link; they choose a password and set up two-factor sign-in in their browser, so never ask the user for a password. Members can comment and like on the website itself.')]
class RegisterAccount extends BaseTool
{
    public function handle(Request $request, MemberService $members): Response
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:60',
            'email' => 'required|email:rfc|max:191',
        ]);

        $key = 'mcp-register:'.\App\Support\Client::ipHash();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->failure('Too many sign-ups from this connection. Please try again later.');
        }
        RateLimiter::hit($key, 3600);

        $result = $members->register($data['name'], $data['email'], true);

        return $result['ok'] ? $this->result($result) : $this->failure($result['message']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The name the user wants to show on the site.')->required(),
            'email' => $schema->string()->description('The user\'s email address. The sign-up link goes there.')->required(),
        ];
    }
}
