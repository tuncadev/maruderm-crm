<?php

namespace App\Console\Commands;

use App\WooOrderSync;
use Illuminate\Console\Command;

class SyncWooOrders extends Command
{
    protected $signature = 'crm:sync-woo-orders {--pages=5 : Maximum pages this cycle (1-50)}';

    protected $description = 'Incrementally read WooCommerce orders into the isolated CRM database';

    public function handle(WooOrderSync $sync): int
    {
        if (! ctype_digit((string) $this->option('pages')) || (int) $this->option('pages') < 1 || (int) $this->option('pages') > 50) {
            $this->error('pages must be between 1 and 50.');

            return self::INVALID;
        }
        $result = $sync->run((int) $this->option('pages'));
        $this->line(json_encode($result));

        return ($result['status'] ?? '') === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
