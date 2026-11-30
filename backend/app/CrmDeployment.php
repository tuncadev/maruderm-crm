<?php

namespace App;

use Illuminate\Support\Facades\File;
use RuntimeException;

/** Fixed server-side deployment configuration. Staff teams and HTTP inputs do not select an installation. */
final class CrmDeployment
{
    public static function isMaruderm(): bool
    {
        return config('crm-deployment.profile') === 'maruderm';
    }

    public static function assertDefaultDatabase(): void
    {
        $driver = config('database.default');
        $database = config('database.connections.'.$driver.'.database');
        $pilotDatabases = config('crm-deployment.maruderm.databases');
        $expected = self::isMaruderm()
            ? ($pilotDatabases[app()->environment()] ?? null)
            : config('crm-deployment.standalone_database');

        if ($driver !== 'mysql' || ! is_string($expected) || $expected === '' || $database !== $expected
            || config('database.connections.mysql.url')
            || (! self::isMaruderm() && in_array(strtolower($expected), $pilotDatabases, true))) {
            throw new RuntimeException('Order synchronization requires the verified environment-specific CRM database.');
        }
    }

    /** Keep the pilot unchanged; block any incorrectly configured standalone app before opening data stores. */
    public static function boot(): void
    {
        if (self::isMaruderm()) {
            return;
        }
        $instance = config('app.crm_instance');
        if (config('crm-deployment.profile') !== 'standalone' || ! is_string($instance)
            || ! preg_match('/\A[a-z][a-z0-9-]{2,47}\z/', $instance) || $instance === 'maruderm') {
            throw new RuntimeException('CRM deployment requires a supported profile and a distinct instance identifier.');
        }

        $appOrigin = self::standaloneHttpsOrigin(config('app.url'));
        $callbackOrigin = self::standaloneHttpsOrigin(config('order-sync.backend_url'));
        if ($appOrigin === null || $callbackOrigin !== $appOrigin) {
            throw new RuntimeException('A standalone CRM requires explicit matching non-Maruderm HTTPS app and callback origins.');
        }

        self::assertDefaultDatabase();
        $username = config('database.connections.mysql.username');
        if (! is_string($username) || trim($username) === '' || strcasecmp(trim($username), 'root') === 0
            || ! config('database.connections.mysql.password') || ! config('app.key')
            || config('app.previous_keys')) {
            throw new RuntimeException('A standalone CRM needs its own encryption key and restricted database account.');
        }

        if (! in_array(config('session.driver'), ['file', 'database'], true)
            || ! in_array(config('cache.default'), ['file', 'database'], true)
            || ! in_array(config('queue.default'), ['sync', 'database'], true)
            || array_any([
                config('session.connection'), config('cache.stores.database.connection'),
                config('cache.stores.database.lock_connection'), config('queue.connections.database.connection'),
                config('queue.failed.database'),
            ], static fn (mixed $name): bool => ! in_array($name, [null, 'mysql'], true))) {
            throw new RuntimeException('A standalone CRM requires local cache, sessions and queue storage.');
        }

        $sessions = storage_path('framework/sessions/'.$instance);
        if (config('session.driver') === 'file') {
            File::ensureDirectoryExists($sessions, 0700);
        }

        config([
            'app.url' => $appOrigin,
            'order-sync.backend_url' => $callbackOrigin,
            'session.cookie' => 'crm-'.$instance.'-session',
            'session.domain' => null,
            'session.encrypt' => true,
            'session.files' => $sessions,
            'cache.prefix' => 'crm-'.$instance.'-cache-',
            'cache.stores.file.path' => storage_path('framework/cache/'.$instance.'/data'),
            'cache.stores.file.lock_path' => storage_path('framework/cache/'.$instance.'/locks'),
        ]);
    }

    private static function standaloneHttpsOrigin(mixed $value): ?string
    {
        $parts = is_string($value) && filter_var($value, FILTER_VALIDATE_URL) ? parse_url($value) : false;
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        if (! str_contains($host, '.') || str_ends_with($host, '.') || filter_var($host, FILTER_VALIDATE_IP)
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }
        foreach (config('crm-deployment.maruderm.reserved_domains') as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return null;
            }
        }
        $port = $parts['port'] ?? 443;

        return $port > 0 ? 'https://'.$host.($port === 443 ? '' : ':'.$port) : null;
    }
}
