<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceProfile extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['url_checks' => 'array', 'revision' => 'integer'];
    }
}
