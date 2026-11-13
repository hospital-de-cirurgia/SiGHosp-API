<?php

namespace Modules\Formularios\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FormVisibilityRule extends Model
{
    public const MATCH_TYPES = ['sector_in', 'sector_pattern'];

    public const EFFECTS = ['hide', 'show_only'];

    protected $fillable = [
        'form_id',
        'name',
        'match_type',
        'match_value',
        'effect',
        'position',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'match_value' => 'array',
            'active' => 'boolean',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'form_visibility_rule_question', 'rule_id', 'question_id');
    }

    /**
     * @return list<int>
     */
    public function questionIds(): array
    {
        $questions = $this->relationLoaded('questions') ? $this->questions : $this->questions()->get();

        return $questions->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
