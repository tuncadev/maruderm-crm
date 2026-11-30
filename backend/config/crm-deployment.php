<?php

return [
    'profile' => env('CRM_DEPLOYMENT_PROFILE', 'maruderm'),
    'standalone_database' => env('CRM_STANDALONE_DATABASE'),
    'standalone_brand_name' => env('CRM_BRAND_NAME'),
    'standalone_brand_logo' => env('CRM_BRAND_LOGO_URL'),
    'maruderm' => [
        'reserved_domains' => ['maruderm.com.ua', 'maruderm.local', 'maruderm.dev', 'maruderm.test', 'maruderm.next', 'maruderm.sale'],
        'databases' => ['local' => 'maruderm_crm', 'production' => 'citymody_crm'],
        'branding_graphql_field' => 'marudermSiteChrome',
        'keycrm_sms' => [
            'api' => 'https://hzlglobal2026.api.keycrm.app',
            'origin' => 'https://hzlglobal2026.keycrm.app',
            'user_agent' => 'Maruderm-CRM/1.0',
            'source_ids' => ['woocommerce' => 2, 'prom' => 3, 'rozetka' => 7, 'kasta' => 8, 'eva' => 9],
        ],
    ],
];
