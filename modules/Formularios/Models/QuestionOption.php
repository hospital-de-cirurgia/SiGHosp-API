<?php

namespace Modules\Formularios\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionOption extends Model
{
    protected $fillable = ['question_id', 'label', 'score', 'position', 'active', 'indicator_tone'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'score' => 'integer'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
