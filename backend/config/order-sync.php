<?php

return [
    'enabled' => (bool) env('ORDER_SYNC_ENABLED', false),
    'database' => env('ORDER_SYNC_DATABASE', 'maruderm_crm'),
    'webhook_secret' => env('WOOCOMMERCE_ORDER_WEBHOOK_SECRET'),
    'stale_seconds' => 360,
];
