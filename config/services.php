<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'zalo_zns' => [
        'enabled' => filter_var(env('ZALO_ZNS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'endpoint' => env('ZALO_ZNS_ENDPOINT', 'https://business.openapi.zalo.me/message/template'),
        'oauth_endpoint' => env('ZALO_ZNS_OAUTH_ENDPOINT', 'https://oauth.zaloapp.com/v4/oa/access_token'),
        'app_id' => env('ZALO_OA_APP_ID', ''),
        'secret_key' => env('ZALO_OA_SECRET_KEY', ''),
        'access_token' => env('ZALO_OA_ACCESS_TOKEN', ''),
        'refresh_token' => env('ZALO_OA_REFRESH_TOKEN', ''),
        'template_id' => env('ZALO_ZNS_EVALUATION_TEMPLATE_ID', ''),
        'mode' => env('ZALO_ZNS_MODE', ''),
        'timeout' => (int) env('ZALO_ZNS_TIMEOUT', 10),
    ],

];
