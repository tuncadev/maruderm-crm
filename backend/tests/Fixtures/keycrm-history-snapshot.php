<?php

/** Synthetic source snapshot spanning the oldest order, a second year, and two overlapping account identities. */
$archiveEntry = static function (string $account, string $family, string $id, string $at,
    array $links = [], array $extra = [], string $provider = 'KeyCRM'): array {
    return ['account' => $account, 'family' => $family, 'id' => $id, 'at' => $at,
        'provider' => $provider, 'links' => $links, ...$extra];
};
$fileBytes = "synthetic attachment\0\x13\x37";
$file = ['bytes' => base64_encode($fileBytes), 'sha256' => hash('sha256', $fileBytes)];
$money = static fn (string $currency, int $minor): array => ['money' => ['currency' => $currency, 'minor' => $minor]];

return [
    'pages' => [
        1 => [
            $archiveEntry('alpha', 'contact', '9', '2017-01-01T00:00:00Z', [], ['data' => ['name' => 'Person Fixture']]),
            $archiveEntry('alpha', 'sku', '8', '2017-01-01T00:00:00Z'),
            $archiveEntry('alpha', 'order', '7', '2017-02-04T00:00:00Z', [['contact', '9'], ['sku', '8']], $money('UAH', 40000)),
            $archiveEntry('alpha', 'payment', '17', '2017-02-04T01:00:00Z', [['order', '7']], $money('UAH', 40000), 'PaymentFixture'),
            $archiveEntry('alpha', 'shipment', '18', '2017-02-06T00:00:00Z', [['order', '7']], [], 'CarrierFixture'),
        ],
        2 => [
            $archiveEntry('alpha', 'receipt', '19', '2017-02-06T01:00:00Z', [['order', '7'], ['payment', '17']], $money('UAH', 40000), 'FiscalFixture'),
            $archiveEntry('alpha', 'refund', '20', '2018-03-01T00:00:00Z', [['order', '7'], ['payment', '17'], ['receipt', '19']], $money('UAH', -3500), 'PaymentFixture'),
            $archiveEntry('alpha', 'attachment', '21', '2017-02-06T03:00:00Z', [['order', '7']], ['file' => $file]),
            $archiveEntry('alpha', 'note', '22', '2017-02-06T04:00:00Z', [['order', '7']], ['data' => ['body' => 'Internal fixture note']]),
            $archiveEntry('alpha', 'tag', '23', '2017-02-06T05:00:00Z', [['order', '7']], ['data' => ['value' => 'fixture-tag']]),
            $archiveEntry('alpha', 'custom_field', '24', '2017-02-06T06:00:00Z', [['order', '7']], ['data' => ['value' => 'historical fixture']]),
            $archiveEntry('alpha', 'audit_event', '25', '2017-02-06T07:00:00Z', [['order', '7']], ['data' => ['event' => 'fixture-status']]),
        ],
        3 => [
            $archiveEntry('beta', 'contact', '9', '2024-01-01T00:00:00Z', [], ['data' => ['name' => 'Other Fixture']]),
            $archiveEntry('beta', 'order', '7', '2024-02-04T00:00:00Z', [['contact', '9']], $money('EUR', 12345)),
            $archiveEntry('beta', 'payment', '17', '2024-02-04T01:00:00Z', [['order', '7']], $money('EUR', 12345), 'PaymentFixture'),
        ],
    ],
    // Actual KeyCRM capability gaps remain unresolved even when this sample's bytes reconcile.
    'coverage' => [
        'buyer_extra_contact_fields' => 'unverified',
        'archived_deleted_records' => 'unverified',
        'inventory_movements' => 'unverified',
        'audit_event_completeness' => 'partial',
        'message_threads' => 'unverified',
        'original_attachment_download' => 'unverified',
        'carrier_event_chain' => 'unverified',
        'fiscal_sale_refund_links' => 'unverified',
    ],
    'digest' => $file['sha256'],
];
