<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceResource extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'size' => 'integer'];
    }
}
