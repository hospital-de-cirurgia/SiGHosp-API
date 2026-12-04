<?php

namespace Modules\Formularios\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Form extends Model
{
    use SoftDeletes;

    public const PRESENTATIONS = ['standard', 'safety_checklist'];

    public const PRESENTATION_STANDARD = 'standard';

    public const IDENTIFICATION_FIELDS = ['patient', 'sector', 'attendance'];

    public const IDENTIFICATION_MODES = ['off', 'optional', 'required'];

    protected $fillable = ['name', 'sector_id', 'active', 'identification', 'created_by', 'presentation'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'identification' => 'array'];
    }

    public function identificationFieldDefs(): HasMany
    {
        return $this->hasMany(FormIdentificationField::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Mapa legado patient/sector/attendance => off|optional|required.
     * Preferência: campos dinâmicos com maps_to; senão JSON em forms.identification.
     *
     * @return array{patient: string, sector: string, attendance: string}
     */
    public function identificationFields(): array
    {
        $defs = $this->relationLoaded('identificationFieldDefs')
            ? $this->identificationFieldDefs
            : $this->identificationFieldDefs()->get();

        if ($defs->isNotEmpty()) {
            $fields = ['patient' => 'off', 'sector' => 'off', 'attendance' => 'off'];
            foreach ($defs as $def) {
                $mapsTo = $def->maps_to;
                if (! in_array($mapsTo, self::IDENTIFICATION_FIELDS, true)) {
                    continue;
                }
                $fields[$mapsTo] = $def->required ? 'required' : 'optional';
            }

            return $fields;
        }

        $stored = is_array($this->identification) ? $this->identification : [];
        if (array_key_exists('record', $stored) && ! array_key_exists('attendance', $stored)) {
            $stored['attendance'] = $stored['record'];
        }
        $fields = [];

        foreach (self::IDENTIFICATION_FIELDS as $field) {
            $mode = $stored[$field] ?? 'optional';
            $fields[$field] = in_array($mode, self::IDENTIFICATION_MODES, true) ? $mode : 'optional';
        }

        return $fields;
    }

    public function asks(string $field): bool
    {
        return $this->identificationFields()[$field] !== 'off';
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * Setores que podem ser escolhidos na avaliação. Vazio libera todos.
     */
    public function allowedSectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class, 'form_sector')->orderBy('name');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'form_user')->withTimestamps();
    }

    /**
     * @return array<int, int>
     */
    public function allowedSectorIds(): array
    {
        $sectors = $this->relationLoaded('allowedSectors') ? $this->allowedSectors : $this->allowedSectors()->get();

        return $sectors->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function allowsSector(?int $sectorId): bool
    {
        if ($sectorId === null) {
            return true;
        }

        $allowed = $this->allowedSectorIds();

        return $allowed === [] || in_array($sectorId, $allowed, true);
    }

    /**
     * Formulários que o usuário enxerga. Lista curta, reusada no `whereIn` das avaliações.
     *
     * @return array<int, int>
     */
    public static function idsVisibleTo(User $user): array
    {
        $resolve = fn () => static::query()->visibleTo($user)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (app()->runningUnitTests()) {
            return $resolve();
        }

        return Cache::remember('formularios.forms.visible.'.$user->id, 30, $resolve);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->whereHas('users', fn (Builder $builder) => $builder->where('users.id', $user->id));
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($this->relationLoaded('users')) {
            return $this->users->contains('id', $user->id);
        }

        return $this->users()->where('users.id', $user->id)->exists();
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function visibilityRules(): HasMany
    {
        return $this->hasMany(FormVisibilityRule::class)->orderBy('position')->orderBy('id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
