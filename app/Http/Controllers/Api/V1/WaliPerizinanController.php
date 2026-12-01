<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\WaliPerizinanIndexRequest;
use App\Http\Resources\PerizinanResource;
use App\Services\PerizinanService;
use Illuminate\Http\JsonResponse;

class WaliPerizinanController extends Controller
{
    public function __construct(private PerizinanService $perizinanService) {}

    public function index(WaliPerizinanIndexRequest $request, int $santri): JsonResponse
    {
        $student = $this->perizinanService->findForWali($santri, $request->user());
        $permits = $this->perizinanService->listForWali($student, $request->validated());

        return response()->json([
            'data' => PerizinanResource::collection($permits)->resolve($request),
            'meta' => [
                'page' => $permits->currentPage(),
                'per_page' => $permits->perPage(),
                'total' => $permits->total(),
            ],
        ]);
    }
}
