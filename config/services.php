<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],


    // Outgoing fetches for link previews and copied pictures. Leave empty on most hosts.
    'fetch' => [
        'proxy' => env('FETCH_PROXY'),
        'ca_bundle' => env('FETCH_CA_BUNDLE'),
    ],

    // The Ownbook Reader list. Sites ask the hub to join it; the hub never needs a GitHub key
    // (see App\Support\Directory). The hub is the Ownbook site at this address.
    'directory' => [
        'hub' => env('OWNBOOK_DIRECTORY_HUB', 'https://faceprintlab.com'),
        'list' => env('OWNBOOK_DIRECTORY_LIST', 'https://raw.githubusercontent.com/Quantum-Billing-Company/ownbook-feed/main/feeds.json'),
    ],

];
