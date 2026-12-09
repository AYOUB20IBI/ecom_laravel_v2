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

    // « Se connecter avec Stripe » (Stripe Connect, plateforme): optional, else the keys are typed in Paramètres › Paiements.
    'stripe' => [
        'connect_client_id' => env('STRIPE_CONNECT_CLIENT_ID'),
        'platform_secret' => env('STRIPE_PLATFORM_SECRET'),
    ],

    // « Se connecter avec PayPal » (PayPal Partner): optional, else the store's REST app keys are typed in the admin.
    'paypal' => [
        'partner_client_id' => env('PAYPAL_PARTNER_CLIENT_ID'),
        'partner_secret' => env('PAYPAL_PARTNER_SECRET'),
        'partner_merchant_id' => env('PAYPAL_PARTNER_MERCHANT_ID'),
        'partner_webhook_id' => env('PAYPAL_PARTNER_WEBHOOK_ID'),
        'partner_mode' => env('PAYPAL_PARTNER_MODE', 'test'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // « Se connecter avec Google » (Paramètres › Google et SEO): OAuth client of the store,
    // Google Cloud › API et services › Identifiants (Application Web).
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

];
