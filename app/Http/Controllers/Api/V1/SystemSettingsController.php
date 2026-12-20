<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SystemSettingsRequest;
use App\Services\SystemSettingsService;
use Illuminate\Http\JsonResponse;

class SystemSettingsController extends Controller
{
    public function show(SystemSettingsService $systemSettingsService): JsonResponse
    {
        return response()->json(['data' => $systemSettingsService->get()]);
    }

    public function update(
        SystemSettingsRequest $request,
        SystemSettingsService $systemSettingsService,
    ): JsonResponse {
        $settings = $systemSettingsService->update(
            $request->validated(),
            (int) $request->user()->id,
        );

        return response()->json(['data' => $settings]);
    }
}
