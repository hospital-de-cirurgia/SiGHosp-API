<?php

namespace Modules\Dashboards\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Formularios\Models\Form;

/**
 * Painel de indicadores. Junta um ou mais formulários (`dashboard_form`); o vínculo pode
 * mapear o formulário inteiro para uma meta satélite (`goal`) — ela aparece no painel, mas
 * fica de fora do total geral. O acesso é concedido por usuário em `dashboard_user`, além
 * do acesso ao módulo `dashboards`; administradores veem todos.
 */
class Dashboard extends Model
{
    protected $fillable = ['name', 'description', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'notification_user_ids' => 'array'];
    }

    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class, 'dashboard_form')
            ->withPivot(['goal', 'position'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    public function tabs(): HasMany
    {
        return $this->hasMany(DashboardTab::class)->orderBy('position')->orderBy('id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'dashboard_user')->withTimestamps();
    }

    /**
     * @return array<int, array{form_id: int, goal: string|null}>
     */
    public function sources(): array
    {
        $forms = $this->relationLoaded('forms') ? $this->forms : $this->forms()->get();

        return $forms->map(fn (Form $form) => [
            'form_id' => (int) $form->id,
            'goal' => $form->pivot->goal ? (string) $form->pivot->goal : null,
        ])->values()->all();
    }

    /**
     * @return array<int, int>
     */
    public function formIds(): array
    {
        return array_column($this->sources(), 'form_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->where('active', true);

        if ($user->isAdmin()) {
            return $query;
        }

        return $query->whereHas('users', fn (Builder $builder) => $builder->where('users.id', $user->id));
    }

    public function isVisibleTo(User $user): bool
    {
        if (! $this->active) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $this->users()->where('users.id', $user->id)->exists();
    }
}
