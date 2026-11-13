<?php

namespace Modules\Formularios\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Evaluation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'form_id',
        'sector_id',
        'patient_name',
        'attendance_number',
        'status',
        'starred_at',
        'confirmed_at',
        'confirmed_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'starred_at' => 'datetime',
        ];
    }

    public function isStarred(): bool
    {
        return $this->starred_at !== null;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function identificationValues(): HasMany
    {
        return $this->hasMany(EvaluationIdentificationValue::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        $ids = Form::idsVisibleTo($user);

        return $ids === []
            ? $query->whereRaw('0 = 1')
            : $query->whereIn($query->getModel()->getTable().'.form_id', $ids);
    }
}
