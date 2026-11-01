<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFiscalLink extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['receipt_total' => 'decimal:2', 'receipt_date' => 'datetime'];
    }
}
