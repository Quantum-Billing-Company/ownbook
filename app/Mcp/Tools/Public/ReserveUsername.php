<?php

namespace App\Mcp\Tools\Public;

use App\Mcp\Tools\BaseTool;
use App\Models\Visitor;
use App\Support\Client;
use App\Support\SocialService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('reserve_username')]
#[Description('Send the user a confirmation link that reserves their name on this site and gives them a visitor_key, without posting a comment. Also use it when the user lost their visitor key. Only call it with the user\'s own email address and their agreement.')]
class ReserveUsername extends BaseTool
{
    public function handle(Request $request, SocialService $social): Response
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:60',
            'email' => 'required|email:rfc|max:190',
        ]);

        if (RateLimiter::tooManyAttempts('reserve:'.Client::ipHash(), 5)) {
            return $this->failure('Too many requests from this connection. Please try again later.');
        }
        RateLimiter::hit('reserve:'.Client::ipHash(), 3600);

        $email = Str::lower($data['email']);
        $visitor = Visitor::firstOrCreate(['email' => $email], ['display_name' => $data['name']]);

        if ($visitor->is_blocked) {
            return $this->failure('This visitor is not allowed on this site.');
        }

        if ($social->nameIsReserved($data['name'], $visitor)) {
            return $this->failure("The name \"{$data['name']}\" is already taken here. Ask the user for another name.");
        }

        $sent = $social->sendVerification($visitor, null, $data['name']);

        return $sent['ok']
            ? $this->result(['ok' => true, 'message' => "A confirmation link was emailed to {$email}. When the user clicks it, the name is reserved and the page shows their visitor_key."])
            : $this->failure('The confirmation email could not be sent: '.$sent['message'].'.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->min(2)->max(60)->description('The name the user wants to reserve.')->required(),
            'email' => $schema->string()->description('The user\'s email address.')->required(),
        ];
    }
}
