<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceWebhookEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['available_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime'];
    }
}
