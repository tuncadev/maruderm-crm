<?php

$standalone = env('CRM_DEPLOYMENT_PROFILE') === 'standalone';

return [
    'backend_urls' => $standalone ? [] : [
        'local' => env('CRM_BACKEND_URL_LOCAL', env('APP_URL')),
        'production' => env('CRM_BACKEND_URL_PRODUCTION'),
    ],
    'backend_url' => $standalone ? env('CRM_BACKEND_URL') : env('CRM_BACKEND_URL', env('APP_ENV') === 'production'
        ? env('CRM_BACKEND_URL_PRODUCTION') : env('CRM_BACKEND_URL_LOCAL', env('APP_URL'))),
    'enabled' => (bool) env('ORDER_SYNC_ENABLED', false),
    'database' => env('ORDER_SYNC_DATABASE', 'maruderm_crm'),
    'webhook_secret' => env('WOOCOMMERCE_ORDER_WEBHOOK_SECRET'),
    'stale_seconds' => 360,
];
