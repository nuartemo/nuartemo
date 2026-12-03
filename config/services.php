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

    'suap' => [
        'enabled' => filled(env('SUAP_CLIENT_ID')) && filled(env('SUAP_CLIENT_SECRET')),
        'client_id' => env('SUAP_CLIENT_ID'),
        'client_secret' => env('SUAP_CLIENT_SECRET'),
        'scope' => (trim((string) env('SUAP_SCOPE')) ?: 'identificacao'),

        /*
         * Administradores iniciais (matrícula SUAP => nome). São promovidos a
         * administrador pelo seed do deploy e também ao entrar pelo SUAP.
         */
        'initial_admins' => [
            '20241024010003' => 'Arthur Vieira',
        ],
    ],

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

];
