<?php

namespace Modules\Dashboards\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardTab extends Model
{
    protected $fillable = ['dashboard_id', 'key', 'name', 'type', 'config', 'position'];

    protected function casts(): array
    {
        return ['config' => 'array', 'position' => 'integer'];
    }

    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(Dashboard::class);
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return data_get($this->config ?? [], $key, $default);
    }
}
