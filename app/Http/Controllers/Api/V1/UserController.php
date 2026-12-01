<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Http\Requests\UserIndexRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private UserService $userService) {}

    public function index(UserIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();

        if ($request->exists('is_active')) {
            $filters['is_active'] = $request->boolean('is_active');
        }

        $users = $this->userService->list($filters);

        return response()->json([
            'data' => UserResource::collection($users)->resolve($request),
            'meta' => [
                'page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user = $this->userService->update(
            $user,
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new UserResource($user);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $result = $this->userService->resetPassword(
            $user,
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                ...UserResource::make($result['user'])->resolve($request),
                'temporary_password' => $result['temporary_password'],
            ],
        ]);
    }

    public function setStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        $user = $this->userService->setStatus(
            $user,
            $request->boolean('is_active'),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new UserResource($user);
    }
}
