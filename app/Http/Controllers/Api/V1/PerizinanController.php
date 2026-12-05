<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BatalkanPerizinanRequest;
use App\Http\Requests\KembaliPerizinanRequest;
use App\Http\Requests\PerizinanIndexRequest;
use App\Http\Requests\SetujuiPerizinanRequest;
use App\Http\Requests\StorePerizinanRequest;
use App\Http\Requests\TolakPerizinanRequest;
use App\Http\Requests\UpdatePerizinanRequest;
use App\Http\Resources\PerizinanResource;
use App\Services\PerizinanService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PerizinanController extends Controller
{
    public function __construct(private PerizinanService $perizinanService) {}

    public function index(PerizinanIndexRequest $request): JsonResponse
    {
        return $this->paginatedResponse(
            $request,
            $this->perizinanService->list($request->validated(), $request->user()),
            $this->perizinanService->counts($request->validated(), $request->user()),
        );
    }

    public function active(PerizinanIndexRequest $request): JsonResponse
    {
        return $this->paginatedResponse(
            $request,
            $this->perizinanService->listActive($request->validated(), $request->user()),
        );
    }

    public function show(Request $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->find($perizinan, $request->user()));
    }

    public function store(StorePerizinanRequest $request): JsonResponse
    {
        $permit = $this->perizinanService->ajukan(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return PerizinanResource::make($permit)->response()->setStatusCode(201);
    }

    public function update(UpdatePerizinanRequest $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->ubah(
            $perizinan,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function approve(SetujuiPerizinanRequest $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->setujui(
            $perizinan,
            $request->user(),
            $request->validated('catatan_keputusan'),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function reject(TolakPerizinanRequest $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->tolak(
            $perizinan,
            $request->validated('catatan_keputusan'),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function depart(Request $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->berangkat(
            $perizinan,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function kembali(KembaliPerizinanRequest $request, int $perizinan): JsonResponse
    {
        $result = $this->perizinanService->kembali(
            $perizinan,
            $request->validated('tgl_kembali_aktual'),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return PerizinanResource::make($result['perizinan'])->response();
    }

    public function cancel(Request $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->batal(
            $perizinan,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function batalkan(BatalkanPerizinanRequest $request, int $perizinan): PerizinanResource
    {
        return new PerizinanResource($this->perizinanService->batalkanDisetujui(
            $perizinan,
            $request->validated('alasan_pembatalan'),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function lampiran(Request $request, int $perizinan)
    {
        $permit = $this->perizinanService->lampiranForPengurus($perizinan, $request->user());
        if ($permit->lampiran_path === null
            || ! Storage::disk('local')->exists($permit->lampiran_path)) {
            throw new NotFoundHttpException('Lampiran perizinan tidak ditemukan.');
        }

        return Storage::disk('local')->download($permit->lampiran_path);
    }

    private function paginatedResponse(
        Request $request,
        LengthAwarePaginator $permits,
        ?array $counts = null,
    ): JsonResponse {
        return response()->json([
            'data' => PerizinanResource::collection($permits)->resolve($request),
            'meta' => [
                'page' => $permits->currentPage(),
                'per_page' => $permits->perPage(),
                'total' => $permits->total(),
                ...($counts === null ? [] : ['counts' => $counts]),
            ],
        ]);
    }
}
