<?php

namespace App;

use App\Models\CommerceOrder;
use App\Models\CommerceSyncState;
use App\Models\CommerceWebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** WooCommerce read model in the CRM's own database. Source credentials and instance define visibility. */
class OrderMirror
{
    public function __construct(private WooCommerceClient $client) {}

    public static function assertDatabase(): void
    {
        $driver = config('database.default');
        $database = config('database.connections.'.$driver.'.database');
        if (app()->environment('testing') && $driver === 'sqlite' && $database === ':memory:' && ! config('database.connections.sqlite.url')) {
            return;
        }
        CrmDeployment::assertDefaultDatabase();
        if ($database !== config('order-sync.database')) {
            throw new RuntimeException('Order synchronization requires the verified environment-specific CRM database.');
        }
    }

    public function enabled(): bool
    {
        return (bool) config('order-sync.enabled');
    }

    public function scope(): string
    {
        return $this->client->identity();
    }

    public function state(): CommerceSyncState
    {
        self::assertDatabase();

        return CommerceSyncState::firstOrCreate(['scope' => $this->scope()])->refresh();
    }

    /** Look up existing polling evidence for the current source; never initialize a cursor on a staff read. */
    public function storedPollingState(): ?CommerceSyncState
    {
        self::assertDatabase();

        return CommerceSyncState::find($this->scope());
    }

    public function metadata(): array
    {
        self::assertDatabase();
        $state = CommerceSyncState::find($this->scope());
        $stale = ! $state?->watermark || $state->watermark->lt(now()->subSeconds(config('order-sync.stale_seconds')));

        $pending = CommerceWebhookEvent::where('scope', $this->scope())->whereNull('processed_at');
        $failed = (clone $pending)->where('attempts', '>', 0)->exists();

        return ['complete' => (bool) $state?->backfill_complete && ! $failed && ! $state?->last_error, 'backfillComplete' => (bool) $state?->backfill_complete, 'pendingWebhooks' => $pending->count(), 'stale' => $stale, 'lastSyncedAt' => $state?->watermark?->toIso8601String(),
            'lastAttemptAt' => $state?->last_attempt_at?->toIso8601String(), 'error' => $failed ? 'webhook_retry' : $state?->last_error, 'revision' => $state?->revision ?? 0];
    }

    public function rows(string $search = ''): array
    {
        self::assertDatabase();
        $rows = CommerceOrder::where('scope', $this->scope())->whereNull('deleted_at')->orderBy('external_id')->get()->map(fn (CommerceOrder $order): array => $order->row_data)->all();

        return MarketplaceRows::search($rows, $search);
    }

    public function find(int $id): ?array
    {
        self::assertDatabase();

        $record = CommerceOrder::where('scope', $this->scope())->where('external_id', $id)->whereNull('deleted_at')->first();
        if (! $record && ! $this->metadata()['complete']) {
            throw new RuntimeException('Order backfill is incomplete.');
        }

        return $record?->detail_data;
    }

    /** Caller serializes source polling and webhook work under one shared scope lock. */
    public function store(array $raw, string $scope): void
    {
        self::assertDatabase();
        if ($scope !== $this->scope() || ! is_int($raw['id'] ?? null) || $raw['id'] < 1 || empty($raw['date_modified_gmt']) || empty($raw['date_created_gmt'])
            || ! preg_match('/^[A-Z]{3}$/', (string) ($raw['currency'] ?? '')) || ! is_numeric($raw['total'] ?? null) || ! is_array($raw['line_items'] ?? null)) {
            throw new RuntimeException('Invalid or replaced order source.');
        }
        $modified = CarbonImmutable::parse($raw['date_modified_gmt'], 'UTC');
        DB::transaction(function () use ($raw, $scope, $modified): void {
            $record = CommerceOrder::where('scope', $scope)->where('external_id', $raw['id'])->lockForUpdate()->first();
            if ($record?->source_modified_at && $record->source_modified_at->gt($modified)) {
                return;
            }
            $reader = app(WooCommerceOrders::class);
            $record ??= new CommerceOrder(['scope' => $scope, 'external_id' => $raw['id']]);
            $record->fill(['source_modified_at' => $modified, 'row_data' => [...$reader->row($raw), 'origin' => 'woocommerce'],
                'detail_data' => $reader->detail($raw), 'deleted_at' => ($raw['status'] ?? '') === 'trash' ? now() : null, 'checked_at' => now()])->save();
        });
    }

    public function missing(int $id, string $scope): void
    {
        self::assertDatabase();
        CommerceOrder::where('scope', $scope)->where('external_id', $id)->update(['deleted_at' => now(), 'source_modified_at' => now(), 'checked_at' => now()]);
    }
}
