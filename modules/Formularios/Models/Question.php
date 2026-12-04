<?php

namespace Modules\Formularios\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Perguntas excluídas no legado (`dt_delete`) chegam com `deleted_at`: somem do formulário,
 * mas as respostas antigas continuam valendo para histórico e dashboards.
 */
class Question extends Model
{
    use SoftDeletes;

    public const GROUP_TYPES = ['standard', 'risk'];

    public const GROUP_TYPE_STANDARD = 'standard';

    public const GROUP_TYPE_RISK = 'risk';

    protected $fillable = ['form_id', 'text', 'icon_url', 'group_name', 'group_name_slim', 'group_type', 'input_type', 'required', 'position', 'generates_indicator'];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'generates_indicator' => 'boolean'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    /**
     * Nome curto do grupo para abas/listas.
     * Ex.: "Meta 1 - Identificação do Paciente" → "Meta 1".
     */
    public static function slimOf(?string $groupName): ?string
    {
        $name = trim((string) $groupName);
        if ($name === '') {
            return null;
        }

        if (preg_match('/^(meta)\s*([\d]+(?:\.[\d]+)?)\b/iu', $name, $matches)) {
            return 'Meta '.$matches[2];
        }

        if (str_contains($name, ' - ')) {
            $left = trim(explode(' - ', $name, 2)[0]);
            if ($left !== '' && mb_strlen($left) <= 32) {
                return $left;
            }
        }

        if (mb_strlen($name) <= 28) {
            return $name;
        }

        $words = preg_split('/\s+/u', $name) ?: [];

        return implode(' ', array_slice($words, 0, 3));
    }
}
