<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreIntegration extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['consumer_key', 'consumer_secret', 'webhook_secret', 'bridge_key', 'bank_accounts'];

    protected function casts(): array
    {
        return ['consumer_key' => 'encrypted', 'consumer_secret' => 'encrypted', 'webhook_secret' => 'encrypted', 'bridge_key' => 'encrypted',
            'bank_accounts' => 'encrypted:array', 'settings' => 'array', 'checks' => 'array',
            'checked_at' => 'datetime', 'revision' => 'integer'];
    }
}
