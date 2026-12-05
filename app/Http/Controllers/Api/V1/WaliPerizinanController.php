<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePerizinanRequest;
use App\Http\Requests\UpdatePerizinanRequest;
use App\Http\Requests\WaliPerizinanIndexRequest;
use App\Http\Resources\PerizinanResource;
use App\Services\PerizinanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

    public function store(StorePerizinanRequest $request, int $santri): JsonResponse
    {
        $permit = $this->perizinanService->ajukan(
            [...$request->validated(), 'santri_id' => $santri],
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return PerizinanResource::make($permit)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $santri, int $perizinan): PerizinanResource
    {
        return new PerizinanResource(
            $this->perizinanService->findForWaliById($santri, $perizinan, $request->user()),
        );
    }

    public function update(UpdatePerizinanRequest $request, int $santri, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->ubahForWali(
            $santri,
            $perizinan,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function destroy(Request $request, int $santri, int $perizinan): JsonResponse
    {
        $this->perizinanService->hapusForWali(
            $santri,
            $perizinan,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(null, 204);
    }

    public function lampiran(Request $request, int $santri, int $perizinan)
    {
        $permit = $this->perizinanService->lampiranForWali(
            $santri,
            $perizinan,
            $request->user(),
        );
        if ($permit->lampiran_path === null
            || ! Storage::disk('local')->exists($permit->lampiran_path)) {
            throw new NotFoundHttpException('Lampiran perizinan tidak ditemukan.');
        }

        return Storage::disk('local')->download($permit->lampiran_path);
    }
}
