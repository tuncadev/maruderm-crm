<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceIntegration extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'checks' => 'array', 'checked_at' => 'datetime', 'revision' => 'integer'];
    }
}
