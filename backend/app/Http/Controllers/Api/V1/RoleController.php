<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Services\RoleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(private RoleService $roles) {}

    public function index(): AnonymousResourceCollection
    {
        return RoleResource::collection(Role::where('guard_name', 'web')->with('permissions')->orderBy('id')->get())
            ->additional(['permissions' => array_column(Permission::cases(), 'value')]);
    }

    public function store(StoreRoleRequest $request): RoleResource
    {
        return new RoleResource($this->roles->create($request->user(), $request->validated('name'), $request->validated('permissions')));
    }

    public function update(UpdateRoleRequest $request, Role $role): RoleResource
    {
        return new RoleResource($this->roles->updatePermissions($request->user(), $role, $request->validated('permissions')));
    }

    public function destroy(Request $request, Role $role): Response
    {
        $this->roles->delete($request->user(), $role);

        return response()->noContent();
    }
}
