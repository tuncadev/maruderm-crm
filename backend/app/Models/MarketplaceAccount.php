<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceAccount extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['username', 'password'];

    protected function casts(): array
    {
        return ['username' => 'encrypted', 'password' => 'encrypted', 'settings' => 'array', 'checks' => 'array',
            'checked_at' => 'datetime', 'revision' => 'integer'];
    }
}
