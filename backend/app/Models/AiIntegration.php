<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiIntegration extends Model
{
    protected $primaryKey = 'provider';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['provider', 'enabled', 'api_key', 'settings', 'revision', 'test_status', 'last_tested_at'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'api_key' => 'encrypted', 'settings' => 'array', 'last_tested_at' => 'datetime', 'revision' => 'integer'];
    }
}
