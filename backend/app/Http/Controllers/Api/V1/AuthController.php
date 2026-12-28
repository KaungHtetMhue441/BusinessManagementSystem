<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth) {}

    public function login(LoginRequest $request): UserResource
    {
        abort_unless($request->hasSession(), 400, 'Login is only available to the web application.');

        return new UserResource($this->auth->login($request, $request->validated()));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function updatePassword(ChangePasswordRequest $request): Response
    {
        $this->auth->changePassword($request, $request->validated('password'));

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request);

        return response()->noContent();
    }
}
