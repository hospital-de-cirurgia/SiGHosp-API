<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'sector_id' => $this->sector_id,
            'sector_name' => $this->sector?->name,
            'external_reference' => $this->external_reference,
            'modules' => $this->moduleIds(),
            'roles' => $this->roleSlugs(),
            'permissions' => $this->permissionKeys(),
            'is_admin' => $this->isAdmin(),
        ];
    }
}
