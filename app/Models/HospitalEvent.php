<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_type_id', 'title', 'month', 'body', 'audience', 'target_ids', 'push', 'scheduled_at'])]
class HospitalEvent extends Model
{
    protected function casts(): array
    {
        return ['action' => 'array', 'push' => 'boolean', 'target_ids' => 'array', 'scheduled_at' => 'datetime', 'published_at' => 'datetime', 'version' => 'integer'];
    }
}
