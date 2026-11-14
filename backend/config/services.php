<?php

return [
    'website_visits' => ['url' => env('WORDPRESS_ANALYTICS_URL'), 'key' => env('WORDPRESS_ANALYTICS_READ_KEY')],

    // EVA Merchant API and Kasta Hub base addresses; credentials are saved in Root > Integrations.
    'eva' => ['url' => env('EVA_API_BASE_URL', 'https://merchant-api.eva.ua/api/v1')],
    'kasta' => ['url' => env('KASTA_API_BASE_URL', 'https://hub.kasta.ua')],
    'meest' => ['url' => env('MEEST_API_BASE_URL', 'https://api.meest.com/v3.0/openAPI')],
    'ukrposhta' => ['url' => env('UKRPOSHTA_API_HOST', 'https://www.ukrposhta.ua')],
    'checkbox' => ['url' => env('CHECKBOX_API_BASE_URL', 'https://api.checkbox.in.ua/api/v1')],
    'vchasno' => ['url' => env('VCHASNO_API_HOST', 'https://kasa.vchasno.ua')],
    // Read-only authenticated KeyCRM app history; no message or automation writes.
    'keycrm_sms' => ['username' => env('KEYCRM_SMS_USERNAME'), 'password' => env('KEYCRM_SMS_PASSWORD')],

    'woocommerce' => [
        'url' => env('WOOCOMMERCE_URL'),
        'key' => env('WOOCOMMERCE_CONSUMER_KEY'),
        'secret' => env('WOOCOMMERCE_CONSUMER_SECRET'),
    ],

    // File tools for the AI chat agents; off unless switched on for this environment (owner request 2026-10-30).
    'ai_workspace' => [
        'enabled' => (bool) env('AI_FILE_TOOLS', false),
        'root' => env('AI_WORKSPACE_ROOT', dirname(base_path())),
    ],

    'wordpress' => [
        'branding_url' => env('WORDPRESS_BRANDING_URL'),
        'crm_key' => env('WORDPRESS_CRM_KEY'),
    ],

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

];
