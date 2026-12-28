<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * @mixin RoleModel
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_system' => Role::tryFrom($this->name) !== null,
            'users_count' => $this->users()->count(),
            'permissions' => $this->permissions->pluck('name'),
        ];
    }
}
