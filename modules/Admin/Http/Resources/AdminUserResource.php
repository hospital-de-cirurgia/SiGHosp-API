<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'modules' => $this->moduleIds(),
            'sector_id' => $this->sector_id,
            'sector_name' => $this->sector?->name,
            'managed_sector_ids' => $this->managedSectors->modelKeys(),
            'form_ids' => $this->formIds(),
            'roles' => $this->roleSlugs(),
            'permissions' => $this->permissionKeys(),
            'is_admin' => $this->isAdmin(),
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'updated_at' => optional($this->updated_at)?->toIso8601String(),
        ];
    }
}
