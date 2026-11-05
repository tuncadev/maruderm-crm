<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollaborationTask extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['order_reference' => 'array', 'version' => 'integer', 'due' => 'date'];
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'collaboration_task_user', 'task_id', 'user_id')->withPivot(['following', 'mentioned'])->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(CollaborationEvent::class, 'task_id');
    }
}
