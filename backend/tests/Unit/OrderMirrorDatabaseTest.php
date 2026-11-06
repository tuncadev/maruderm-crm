<?php

namespace Tests\Unit;

use App\OrderMirror;
use Tests\TestCase;

class OrderMirrorDatabaseTest extends TestCase
{
    public function test_only_explicitly_verified_environment_database_pairs_are_accepted_without_connecting(): void
    {
        $original = app()->environment();
        try {
            foreach (['local' => 'maruderm_crm', 'production' => 'citymody_crm'] as $environment => $database) {
                app()->detectEnvironment(fn () => $environment);
                config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database,
                    'database.connections.mysql.url' => null, 'order-sync.database' => $database]);
                OrderMirror::assertDatabase();
                $this->addToAssertionCount(1);
            }
        } finally {
            app()->detectEnvironment(fn () => $original);
        }
    }

    public function test_foreign_cross_environment_and_url_override_targets_are_rejected(): void
    {
        $original = app()->environment();
        try {
            foreach ([
                ['production', 'wordpress', 'wordpress', null],
                ['production', 'maruderm_crm', 'maruderm_crm', null],
                ['local', 'citymody_crm', 'citymody_crm', null],
                ['production', 'citymody_crm', 'maruderm_crm', null],
                ['staging', 'citymody_crm', 'citymody_crm', null],
                ['production', 'citymody_crm', 'citymody_crm', 'mysql://override.invalid/wordpress'],
            ] as [$environment, $database, $configured, $url]) {
                app()->detectEnvironment(fn () => $environment);
                config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database,
                    'database.connections.mysql.url' => $url, 'order-sync.database' => $configured]);
                try {
                    OrderMirror::assertDatabase();
                    $this->fail('An unverified database target was accepted.');
                } catch (\RuntimeException $error) {
                    $this->assertStringContainsString('verified environment-specific CRM database', $error->getMessage());
                }
            }
        } finally {
            app()->detectEnvironment(fn () => $original);
        }
    }
}
