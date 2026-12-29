<?php

namespace App\Models;

use App\Auth\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;

#[Fillable(['name', 'username', 'email', 'password', 'external_reference', 'sector_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements CanResetPasswordContract
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, Notifiable;

    /** @var list<string>|null */
    private ?array $permissionKeyCache = null;

    /** @var list<string>|null */
    private ?array $roleSlugCache = null;

    private ?bool $adminCache = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function managedSectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class, 'sector_managers');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(UserModule::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }

    /**
     * Formulários que o usuário enxerga no módulo Formulários (`form_user`).
     *
     * @return BelongsToMany<Form, $this>
     */
    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(Form::class, 'form_user')->withTimestamps();
    }

    /**
     * @return list<int>
     */
    public function formIds(): array
    {
        if ($this->relationLoaded('forms')) {
            return $this->forms->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        return $this->forms()->pluck('forms.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @return array<int, string>
     */
    public function moduleIds(): array
    {
        return $this->modules()->pluck('module')->all();
    }

    public function canAccessModule(string $module): bool
    {
        return $this->modules()->where('module', $module)->exists();
    }

    public function canManageCommunications(): bool
    {
        return (config('modules.admin.enabled') && $this->isAdmin())
            || (config('modules.comunicacao.enabled') && ($this->isAdmin() || $this->canAccessModule('comunicacao')));
    }

    public function isAdmin(): bool
    {
        if ($this->adminCache !== null) {
            return $this->adminCache;
        }

        return $this->adminCache = in_array(Role::ADMIN, $this->roleSlugs(), true);
    }

    /**
     * @return list<string>
     */
    public function roleSlugs(): array
    {
        if ($this->roleSlugCache !== null) {
            return $this->roleSlugCache;
        }

        if ($this->relationLoaded('roles')) {
            return $this->roleSlugCache = $this->roles->pluck('slug')->map(fn ($slug) => (string) $slug)->all();
        }

        return $this->roleSlugCache = $this->roles()->pluck('slug')->map(fn ($slug) => (string) $slug)->all();
    }

    /**
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if ($this->permissionKeyCache !== null) {
            return $this->permissionKeyCache;
        }

        if ($this->isAdmin()) {
            return $this->permissionKeyCache = Permissions::all();
        }

        return $this->permissionKeyCache = $this->roles()
            ->with('permissions')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('key'))
            ->unique()
            ->values()
            ->map(fn ($key) => (string) $key)
            ->all();
    }

    public function hasPermission(string $key): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array($key, $this->permissionKeys(), true);
    }

    public function assignRole(string $slug): void
    {
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $this->roles()->syncWithoutDetaching([$role->id]);
        $this->forgetPermissionCache();
    }

    public function forgetPermissionCache(): void
    {
        $this->permissionKeyCache = null;
        $this->roleSlugCache = null;
        $this->adminCache = null;
    }
}
