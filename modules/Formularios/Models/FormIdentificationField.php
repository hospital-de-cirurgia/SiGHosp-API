<?php

namespace Modules\Formularios\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormIdentificationField extends Model
{
    public const INPUT_TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'select'];

    public const MAPS_TO = ['patient', 'sector', 'attendance'];

    protected $fillable = [
        'form_id',
        'key',
        'label',
        'input_type',
        'required',
        'position',
        'col_size',
        'placeholder',
        'icon',
        'options_source',
        'option_ids',
        'options',
        'maps_to',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'position' => 'integer',
            'option_ids' => 'array',
            'options' => 'array',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(EvaluationIdentificationValue::class, 'field_id');
    }
}
