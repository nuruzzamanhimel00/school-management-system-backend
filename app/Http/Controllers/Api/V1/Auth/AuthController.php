<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\Auth\AuthSessionResource;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): AuthSessionResource
    {
        $result = $this->auth->login(
            $request->string('login')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name', (string) $request->userAgent())->toString() ?: 'api',
        );

        return new AuthSessionResource($result['user'], $result['token'], $result['expires_at']);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($this->user($request), $request->bearerToken());

        return response()->noContent();
    }

    public function logoutAll(Request $request): Response
    {
        $this->auth->logoutAll($this->user($request));

        return response()->noContent();
    }

    public function me(Request $request): AuthSessionResource
    {
        return new AuthSessionResource($this->user($request));
    }

    public function updateProfile(UpdateProfileRequest $request): AuthSessionResource
    {
        $user = $this->auth->updateProfile(
            $this->user($request),
            $request->safe()->except('avatar'),
            $request->file('avatar'),
        );

        return new AuthSessionResource($user);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->auth->changePassword(
            $this->user($request),
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
            $request->bearerToken(),
        );

        return response()->json(['message' => __('messages.password_changed')]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->auth->sendResetLink($request->string('email')->toString());

        return response()->json(['message' => __('messages.forgot_password_sent')]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->auth->resetPassword(
            $request->string('email')->toString(),
            $request->string('token')->toString(),
            $request->string('password')->toString(),
        );

        return response()->json(['message' => __('passwords.reset')]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
