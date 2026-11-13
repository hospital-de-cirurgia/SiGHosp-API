<?php

namespace Modules\Formularios\Services;

use Illuminate\Support\Collection;
use Modules\Formularios\Models\Sector;

class SectorService
{
    /**
     * @return Collection<int, Sector>
     */
    public function listActive(): Collection
    {
        return Sector::query()->where('active', true)->orderBy('name')->get();
    }

    /**
     * @param  array{name: string, active?: bool}  $data
     */
    public function create(array $data): Sector
    {
        return Sector::query()->create([
            'name' => mb_strtoupper(trim($data['name']), 'UTF-8'),
            'active' => (bool) ($data['active'] ?? true),
        ]);
    }
}
