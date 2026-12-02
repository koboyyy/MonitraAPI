<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\KehadiranFormRequest;
use App\Http\Requests\KehadiranIndexRequest;
use App\Http\Requests\KehadiranRekapRequest;
use App\Http\Requests\StoreKehadiranBulkRequest;
use App\Http\Requests\StoreKehadiranRequest;
use App\Http\Requests\UpdateKehadiranRequest;
use App\Http\Requests\WaliKehadiranRequest;
use App\Http\Resources\KehadiranFormResource;
use App\Http\Resources\KehadiranRekapResource;
use App\Http\Resources\KehadiranResource;
use App\Services\KehadiranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class KehadiranController extends Controller
{
    public function __construct(private KehadiranService $kehadiranService) {}

    public function form(KehadiranFormRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $santris = $this->kehadiranService->form(
            (int) $filters['jenis_kegiatan_id'],
            Carbon::createFromFormat('Y-m-d', $filters['tanggal'])->startOfDay(),
            $filters,
            $request->user(),
        );

        return response()->json([
            'data' => KehadiranFormResource::collection($santris)->resolve($request),
        ]);
    }

    public function index(KehadiranIndexRequest $request): JsonResponse
    {
        $attendances = $this->kehadiranService->list($request->validated(), $request->user());

        return response()->json([
            'data' => KehadiranResource::collection($attendances)->resolve($request),
            'meta' => [
                'page' => $attendances->currentPage(),
                'per_page' => $attendances->perPage(),
                'total' => $attendances->total(),
            ],
        ]);
    }

    public function show(Request $request, int $kehadiran): KehadiranResource
    {
        return new KehadiranResource($this->kehadiranService->find($kehadiran, $request->user()));
    }

    public function store(StoreKehadiranRequest $request): JsonResponse
    {
        $attendance = $this->kehadiranService->store(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return KehadiranResource::make($attendance)
            ->response()
            ->setStatusCode($attendance->wasRecentlyCreated ? 201 : 200);
    }

    public function bulk(StoreKehadiranBulkRequest $request): JsonResponse
    {
        $attendances = $this->kehadiranService->storeBulk(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );
        $hasNewRecords = $attendances->contains(fn ($attendance): bool => $attendance->wasRecentlyCreated);

        return response()->json([
            'data' => [
                'disimpan' => $attendances->count(),
                'kehadiran' => KehadiranResource::collection($attendances)->resolve($request),
            ],
        ], $hasNewRecords ? 201 : 200);
    }

    public function update(UpdateKehadiranRequest $request, int $kehadiran): KehadiranResource
    {
        return new KehadiranResource($this->kehadiranService->update(
            $kehadiran,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function rekap(KehadiranRekapRequest $request): JsonResponse
    {
        return response()->json([
            'data' => KehadiranRekapResource::collection(
                $this->kehadiranService->rekap($request->validated(), $request->user()),
            )->resolve($request),
        ]);
    }

    public function waliIndex(WaliKehadiranRequest $request, int $santri): JsonResponse
    {
        return response()->json([
            'data' => $this->kehadiranService->rekapBulananWali(
                $santri,
                $request->validated('bulan'),
                $request->user(),
            ),
        ]);
    }
}
