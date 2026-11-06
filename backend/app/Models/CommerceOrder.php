<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceOrder extends Model
{
    protected $guarded = [];

    protected $hidden = ['row_data', 'detail_data'];

    protected function casts(): array
    {
        return ['row_data' => 'encrypted:array', 'detail_data' => 'encrypted:array', 'source_modified_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime', 'checked_at' => 'immutable_datetime'];
    }
}
