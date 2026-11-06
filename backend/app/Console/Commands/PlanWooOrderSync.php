<?php

namespace App\Console\Commands;

use App\OrderMirror;
use App\WooCommerceClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PlanWooOrderSync extends Command
{
    protected $signature = 'crm:plan-order-sync';

    protected $description = 'Read-only target/source preflight and reviewable environment-specific activation plan';

    public function handle(WooCommerceClient $client, OrderMirror $mirror): int
    {
        try {
            OrderMirror::assertDatabase();
            $migration = '2026_11_06_095907_create_commerce_order_mirror_tables.php';
            $tables = ['commerce_orders', 'commerce_sync_states', 'commerce_webhook_events'];
            $existing = array_values(array_filter($tables, fn (string $table): bool => Schema::hasTable($table)));
            if ($existing !== []) {
                throw new \RuntimeException('Mirror tables already exist; review required.');
            }
            $response = $client->get('orders', ['per_page' => 1, '_fields' => 'id,date_modified_gmt']);
            $count = filter_var($response->header('X-WP-Total'), FILTER_VALIDATE_INT);
            if ($count === false || $count < 0) {
                throw new \RuntimeException('Source count unavailable.');
            }
            $database = config('database.connections.mysql.database');
            $environment = app()->environment();
            $plan = ['environment' => $environment, 'database' => $database, 'store' => rtrim($client->credentials()['url'], '/'), 'scope' => $mirror->scope(),
                'migration' => $migration, 'migration_sha256' => hash_file('sha256', database_path('migrations/'.$migration)),
                'tables' => $tables, 'existing_tables' => $existing, 'source_order_count' => $count, 'poll_minutes' => 2,
                'deletions' => 0, 'external_order_writes' => 0, 'webhook_url' => rtrim((string) config('order-sync.backend_url'), '/').'/api/v1/webhooks/woocommerce/orders',
                'webhook_topics' => ['order.created', 'order.updated', 'order.deleted', 'order.restored']];
            $encoded = json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $code = 'SYNC-'.strtoupper(substr(hash('sha256', $encoded), 0, 10));
            $relative = 'tmp/order-sync'.($environment === 'production' ? '/production' : '');
            $folder = dirname(base_path()).'/'.$relative;
            if (! is_dir($folder)) {
                mkdir($folder, 0700, true);
            }
            chmod($folder, 0700);
            foreach (['plan.json' => $encoded, 'REPORT.md' => "Activation plan $code\n\nEnvironment: $environment\nDatabase: $database\nSource orders at preflight: $count\nThree new tables; no existing row or schema deletion.\nPolling: every two minutes. Only CRM order copies are written.\nWordPress webhook registration and a new shared secret require separate approval.\n",
                'changes.csv' => "target,action\ncommerce_orders,create\ncommerce_sync_states,create\ncommerce_webhook_events,create\n"] as $name => $content) {
                $path = $folder.'/'.$name;
                touch($path);
                chmod($path, 0600);
                file_put_contents($path, $content);
            }
            $this->line(json_encode(['confirmation' => $code, 'database' => $plan['database'], 'source_orders' => $count,
                'tables' => $tables, 'poll_minutes' => 2, 'plan' => $relative.'/plan.json']));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Read-only preflight unavailable; no schema, grants or order records changed.');

            return self::FAILURE;
        }
    }
}
