<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceTokenRegisterRequest;
use App\Http\Requests\DeviceTokenUnregisterRequest;
use App\Services\DeviceTokenService;
use Illuminate\Http\JsonResponse;

class DeviceTokenController extends Controller
{
    public function __construct(private DeviceTokenService $deviceTokenService) {}

    public function store(DeviceTokenRegisterRequest $request): JsonResponse
    {
        $created = $this->deviceTokenService->register(
            $request->user(),
            $request->validated('token'),
            $request->validated('platform'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(
            ['data' => ['registered' => true]],
            $created ? 201 : 200,
        );
    }

    public function destroy(DeviceTokenUnregisterRequest $request): JsonResponse
    {
        $deleted = $this->deviceTokenService->unregister(
            $request->user(),
            $request->validated('token'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['deleted' => $deleted]]);
    }
}
