<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceSyncState extends Model
{
    protected $primaryKey = 'scope';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['watermark' => 'immutable_datetime', 'window_start' => 'immutable_datetime', 'window_end' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime', 'last_success_at' => 'immutable_datetime', 'backfill_complete' => 'boolean', 'revision' => 'integer', 'next_page' => 'integer'];
    }
}
