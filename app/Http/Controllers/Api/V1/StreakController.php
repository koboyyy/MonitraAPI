<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StreakRequest;
use App\Models\Santri;
use App\Services\SantriAccessService;
use App\Services\StreakSantriService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StreakController extends Controller
{
    public function __construct(
        private StreakSantriService $streakService,
        private SantriAccessService $santriAccessService,
    ) {}

    public function show(StreakRequest $request, int $santri): JsonResponse
    {
        if (! $this->santriAccessService->santriScope($request->user())->whereKey($santri)->exists()) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }

        $data = $this->streakService->untukSantri(
            $santri,
            $request->validated('bulan'),
        );

        return response()->json(['data' => ['santri_id' => $santri] + $data]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->streakService->ringkasanUntukPengurus($request->user()),
        ]);
    }

    public function waliShow(StreakRequest $request, int $santri): JsonResponse
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santri)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }

        $data = $this->streakService->untukSantri(
            $santri,
            $request->validated('bulan'),
        );

        return response()->json(['data' => ['santri_id' => $santri] + $data]);
    }
}
