<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingIntegration extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['api_key', 'settings'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'settings' => 'encrypted:array', 'checks' => 'array',
            'checked_at' => 'datetime', 'revision' => 'integer'];
    }
}
