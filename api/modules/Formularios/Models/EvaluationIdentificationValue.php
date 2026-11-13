<?php

namespace Modules\Formularios\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluationIdentificationValue extends Model
{
    protected $fillable = [
        'evaluation_id',
        'field_id',
        'value',
    ];

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(FormIdentificationField::class, 'field_id');
    }
}
