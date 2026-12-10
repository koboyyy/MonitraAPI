<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AuthenticationFailedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterWaliRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Services\WaliRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private AuthService $authService) {}

    public function registerWali(RegisterWaliRequest $request, WaliRegistrationService $registrationService): JsonResponse
    {
        $user = $registrationService->register(
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => (new UserResource($user))->resolve($request),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $tokens = $this->authService->login(
            $request->validated('username'),
            $request->validated('password'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_in' => $tokens['expires_in'],
                'user' => (new UserResource($tokens['user']))->resolve($request),
            ],
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationFailedException(__('api.errors.unauthenticated'));
        }

        $token = $this->currentToken($request);
        $tokens = $this->authService->refreshToken(
            $user,
            $token,
        );

        return response()->json([
            'data' => [
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_in' => $tokens['expires_in'],
                'user' => (new UserResource($tokens['user']))->resolve($request),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationFailedException(__('api.errors.unauthenticated'));
        }

        $deviceToken = $request->filled('device_token') ? $request->string('device_token')->toString() : null;
        $this->authService->logout($user, $this->currentToken($request), $deviceToken);

        return response()->json(['data' => ['message' => __('api.auth.logged_out')]]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationFailedException(__('api.errors.unauthenticated'));
        }

        $changed = $this->authService->changePassword(
            $user,
            $request->validated('current_password'),
            $request->validated('password'),
            $request->ip(),
            $request->userAgent(),
        );

        if (! $changed) {
            throw ValidationException::withMessages([
                'current_password' => [__('validation.current_password')],
            ]);
        }

        return response()->json(['data' => ['message' => __('api.auth.password_changed')]]);
    }

    private function currentToken(Request $request): PersonalAccessToken
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            throw new AuthenticationFailedException(__('api.errors.unauthenticated'));
        }

        return $token;
    }
}
