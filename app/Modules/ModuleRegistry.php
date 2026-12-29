<?php

namespace App\Modules;

use App\Models\User;

class ModuleRegistry
{
    /**
     * @param  array<string, array<string, mixed>>  $modules
     */
    public function __construct(private readonly array $modules) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function enabled(): array
    {
        return array_filter($this->modules, fn (array $module) => ! empty($module['enabled']));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        return $this->enabled()[$id] ?? null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function accessibleBy(User $user): array
    {
        $granted = $user->moduleIds();
        if ($user->isAdmin()) {
            $granted[] = 'admin';
            $granted[] = 'comunicacao';
        }

        return array_filter(
            $this->enabled(),
            fn (array $module, string $id) => in_array($id, array_values(array_unique($granted)), true),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
