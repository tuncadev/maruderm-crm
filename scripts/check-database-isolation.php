<?php

/** Read-only local account audit. Never prints grants, credentials or server errors. */
require __DIR__.'/../backend/vendor/autoload.php';

try {
    $env = Dotenv\Dotenv::parse(file_get_contents(__DIR__.'/../backend/.env'));
    $expected = 'maruderm_crm';
    if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || ($env['DB_DATABASE'] ?? '') !== $expected || ! empty($env['DB_URL'])) {
        throw new RuntimeException('unexpected_configuration');
    }
    $pdo = new PDO('mysql:host='.($env['DB_HOST'] ?? '127.0.0.1').';port='.($env['DB_PORT'] ?? '3306').';dbname='.$expected,
        $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    $unsafe = 0;
    foreach ($pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        $usage = preg_match('/^GRANT USAGE ON \*\.\* TO /', $grant);
        $own = preg_match('/^GRANT [A-Z_, ()]+ ON `'.preg_quote($expected, '/').'`\.\* TO /', $grant);
        if ((! $usage && ! $own) || str_contains($grant, 'WITH GRANT OPTION')) {
            $unsafe++;
        }
    }
    echo json_encode(['database' => $expected, 'isolated' => $unsafe === 0, 'unexpectedGrantCount' => $unsafe], JSON_THROW_ON_ERROR).PHP_EOL;
    exit($unsafe === 0 ? 0 : 1);
} catch (Throwable) {
    echo json_encode(['isolated' => null, 'status' => 'verification_unavailable']).PHP_EOL;
    exit(2);
}
