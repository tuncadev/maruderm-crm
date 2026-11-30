<?php

namespace Tests\Unit;

use App\CrmDeployment;
use App\Models\User;
use App\Notifications\PasswordSetupNotification;
use App\OrderMirror;
use App\SourceIdentity;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CrmDeploymentTest extends TestCase
{
    public function test_existing_maruderm_instance_fingerprints_are_unchanged(): void
    {
        foreach (['local' => 'maruderm_crm', 'production' => 'citymody_crm'] as $environment => $database) {
            app()->detectEnvironment(fn () => $environment);
            config(['app.crm_instance' => 'maruderm', 'database.default' => 'mysql',
                'database.connections.mysql.database' => $database, 'order-sync.database' => $database]);

            $appUrl = config('app.url');
            $callbackUrl = config('order-sync.backend_url');
            $cookie = config('session.cookie');
            $prefix = config('cache.prefix');
            CrmDeployment::boot();
            OrderMirror::assertDatabase();

            $this->assertSame(hash('sha256', json_encode(['maruderm', 'mysql', $database])), SourceIdentity::instance());
            $this->assertSame($appUrl, config('app.url'));
            $this->assertSame($callbackUrl, config('order-sync.backend_url'));
            $this->assertSame($cookie, config('session.cookie'));
            $this->assertSame($prefix, config('cache.prefix'));
        }
    }

    public function test_standalone_uses_distinct_runtime_namespaces_without_a_database_connection(): void
    {
        DB::shouldReceive('connection')->never();
        $identities = [];
        $cookies = [];
        $paths = [];
        $prefixes = [];
        foreach (['second-store' => 'second_store_crm', 'third-store' => 'third_store_crm'] as $id => $database) {
            $this->configureStandalone($id, $database);
            CrmDeployment::boot();
            OrderMirror::assertDatabase();

            $identities[] = SourceIdentity::instance();
            $cookies[] = config('session.cookie');
            $paths[] = config('cache.stores.file.path');
            $prefixes[] = config('cache.prefix');
            $this->assertTrue(config('session.encrypt'));
            $this->assertNull(config('session.domain'));
        }

        foreach ([$identities, $cookies, $paths, $prefixes] as $values) {
            $this->assertNotSame($values[0], $values[1]);
        }
    }

    public function test_password_link_and_order_callback_use_only_the_standalone_origin(): void
    {
        $this->configureStandalone('second-store', 'second_store_crm');
        config(['app.url' => 'https://CRM.second-store.example.test:443/',
            'order-sync.backend_url' => 'https://crm.second-store.example.test',
            'order-sync.backend_urls' => ['local' => 'https://crm.maruderm.local']]);
        CrmDeployment::boot();

        $recipient = new User(['email' => 'staff@example.test']);
        $link = (new PasswordSetupNotification('fixture-token'))->resetUrl($recipient);
        $this->assertSame('https://crm.second-store.example.test/password/set#token=fixture-token&email=staff%40example.test', $link);
        $this->assertSame('https://crm.second-store.example.test', config('order-sync.backend_url'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function unsafeConfiguration(): iterable
    {
        yield 'profile typo' => [['crm-deployment.profile' => 'standlone']];
        yield 'inherited Maruderm instance' => [['app.crm_instance' => 'maruderm']];
        yield 'missing explicit database' => [['crm-deployment.standalone_database' => null]];
        yield 'foreign database' => [['database.connections.mysql.database' => 'wordpress']];
        yield 'pilot production database' => [['database.connections.mysql.database' => 'CITYMODY_CRM', 'crm-deployment.standalone_database' => 'CITYMODY_CRM']];
        yield 'pilot local database' => [['database.connections.mysql.database' => 'maruderm_crm', 'crm-deployment.standalone_database' => 'maruderm_crm']];
        yield 'DSN override' => [['database.connections.mysql.url' => 'mysql://override.invalid/wordpress']];
        yield 'root database account' => [['database.connections.mysql.username' => 'root']];
        yield 'missing key' => [['app.key' => null]];
        yield 'reused previous keys' => [['app.previous_keys' => ['old-test-key']]];
        yield 'alternate cache database connection' => [['cache.stores.database.connection' => 'external']];
        yield 'alternate session database connection' => [['session.connection' => 'external']];
        yield 'missing explicit callback' => [['order-sync.backend_url' => null]];
        yield 'missing or insecure app URL' => [['app.url' => 'http://localhost']];
        yield 'inherited pilot app URL' => [['app.url' => 'https://crm.maruderm.local']];
        yield 'inherited pilot callback URL' => [['order-sync.backend_url' => 'https://crm.maruderm.com.ua']];
        yield 'same pilot origin for both settings' => [['app.url' => 'https://CRM.Maruderm.com.ua:443/', 'order-sync.backend_url' => 'https://CRM.Maruderm.com.ua:443/']];
        yield 'standalone origins disagree' => [['order-sync.backend_url' => 'https://crm.other-store.example.test']];
        yield 'standalone origin ports disagree' => [['order-sync.backend_url' => 'https://crm.second-store.example.test:8443']];
        yield 'matching path-bearing URLs' => [['app.url' => 'https://crm.second-store.example.test/tenant', 'order-sync.backend_url' => 'https://crm.second-store.example.test/tenant']];
        yield 'matching credential-bearing URLs' => [['app.url' => 'https://user:pass@crm.second-store.example.test/', 'order-sync.backend_url' => 'https://user:pass@crm.second-store.example.test/']];
        yield 'shared queue' => [['queue.default' => 'redis']];
    }

    #[DataProvider('unsafeConfiguration')]
    public function test_unsafe_standalone_configuration_fails_before_connection(array $override): void
    {
        $this->configureStandalone('second-store', 'second_store_crm');
        config($override);
        DB::shouldReceive('connection')->never();

        $this->expectException(RuntimeException::class);
        CrmDeployment::boot();
    }

    public function test_mirror_requires_its_own_explicit_database_confirmation(): void
    {
        $this->configureStandalone('second-store', 'second_store_crm');
        CrmDeployment::boot();
        config(['order-sync.database' => 'third_store_crm']);

        $this->expectExceptionMessage('verified environment-specific CRM database');
        OrderMirror::assertDatabase();
    }

    private function configureStandalone(string $id, string $database): void
    {
        config([
            'crm-deployment.profile' => 'standalone', 'app.crm_instance' => $id,
            'app.url' => 'https://crm.'.$id.'.example.test', 'order-sync.backend_url' => 'https://crm.'.$id.'.example.test',
            'crm-deployment.standalone_database' => $database, 'database.default' => 'mysql',
            'database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null,
            'database.connections.mysql.username' => 'fixture_user', 'database.connections.mysql.password' => 'fixture_password',
            'order-sync.database' => $database, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.previous_keys' => [], 'session.driver' => 'database', 'cache.default' => 'database',
            'queue.default' => 'database', 'queue.failed.database' => 'mysql',
        ]);
    }
}
