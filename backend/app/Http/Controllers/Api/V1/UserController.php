<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\UpdateUserRolesRequest;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function __construct(private UserAccessService $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        return UserResource::collection(User::with('roles')
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'email'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString());
    }

    public function store(StoreUserRequest $request): UserResource
    {
        return new UserResource($this->access->create($request->user(), $request->safe()->only(['name', 'email', 'password']), $request->validated('roles')));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        return new UserResource($this->access->updateProfile($request->user(), $user, $request->validated()));
    }

    public function resetPassword(ResetPasswordRequest $request, User $user): Response
    {
        $this->access->resetPassword($request->user(), $user, $request->validated('password'));

        return response()->noContent();
    }

    public function updateRoles(UpdateUserRolesRequest $request, User $user): UserResource
    {
        return new UserResource($this->access->syncRoles($request->user(), $user, $request->validated('roles')));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        return new UserResource($this->access->changeStatus($request->user(), $user, $request->enum('status', UserStatus::class)));
    }
}
