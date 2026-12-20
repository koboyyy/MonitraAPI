<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RaporCatatanRequest;
use App\Http\Requests\RaporIndexRequest;
use App\Http\Requests\RaporSettingRequest;
use App\Models\RaporMingguan;
use App\Models\Santri;
use App\Services\RaporPdfService;
use App\Services\RaporService;
use App\Services\RaporSettingService;
use App\Services\SantriAccessService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RaporMingguanController extends Controller
{
    public function __construct(
        private RaporService $raporService,
        private RaporSettingService $settingService,
        private RaporPdfService $pdfService,
        private SantriAccessService $santriAccessService,
    ) {}

    public function index(RaporIndexRequest $request): JsonResponse
    {
        $result = $this->raporService->list($request->validated(), $request->user());

        return response()->json([
            'data' => $result['rapors']->getCollection()->map(fn (RaporMingguan $rapor): array => [
                'id' => $rapor->id,
                'santri' => [
                    'id' => $rapor->santri->id,
                    'nis' => $rapor->santri->nis,
                    'nama' => $rapor->santri->nama,
                ],
                'dijadwalkan_pada' => $rapor->dijadwalkan_pada->toIso8601String(),
                'status' => $rapor->status->value,
            ])->all(),
            'meta' => [
                'page' => $result['rapors']->currentPage(),
                'per_page' => $result['rapors']->perPage(),
                'total' => $result['rapors']->total(),
                ...$result['meta'],
            ],
        ]);
    }

    public function show(Request $request, int $rapor): JsonResponse
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());

        return response()->json(['data' => $this->raporService->pratinjau($raporModel)]);
    }

    public function catatan(RaporCatatanRequest $request, int $rapor): JsonResponse
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());
        $updated = $this->raporService->catatan(
            $raporModel,
            (string) $request->validated('catatan_ustadz'),
            $request->user(),
        );

        return response()->json(['data' => ['status' => $updated->status->value, 'catatan_ustadz' => $updated->catatan_ustadz]]);
    }

    public function siap(Request $request, int $rapor): JsonResponse
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());

        return response()->json(['data' => ['status' => $this->raporService->siap($raporModel, $request->user())->status->value]]);
    }

    public function kirim(Request $request, int $rapor): JsonResponse
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());
        $updated = $this->raporService->kirim($raporModel, $request->user());

        return response()->json(['data' => ['status' => $updated->status->value]]);
    }

    public function kirimUlang(Request $request, int $rapor): JsonResponse
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());
        $updated = $this->raporService->kirimUlang($raporModel, $request->user());

        return response()->json(['data' => ['status' => $updated->status->value, 'push_status' => 'pending']]);
    }

    public function pdf(Request $request, int $rapor)
    {
        $raporModel = $this->raporService->findForScope($rapor, $request->user());

        return response($this->pdfService->render($raporModel), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rapor-mingguan-'.$rapor.'.pdf"',
        ]);
    }

    public function waliArsip(Request $request, int $santri): JsonResponse
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santri)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }
        $result = $this->raporService->waliArsip($santri, $request->user());

        return response()->json([
            'data' => $result['rapors']->getCollection()->map(fn (RaporMingguan $rapor): array => [
                ...$rapor->data,
                'id' => (int) $rapor->id,
            ])->all(),
            'meta' => [
                'page' => $result['rapors']->currentPage(),
                'per_page' => $result['rapors']->perPage(),
                'total' => $result['rapors']->total(),
                'rapor_berikutnya' => $result['rapor_berikutnya'],
            ],
        ]);
    }

    public function waliShow(Request $request, int $santri, int $rapor): JsonResponse
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santri)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }

        $raporModel = $this->raporService->waliFind($santri, $rapor);

        return response()->json(['data' => $raporModel->data]);
    }

    public function waliPdf(Request $request, int $santri, int $rapor)
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santri)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }
        $raporModel = $this->raporService->waliFind($santri, $rapor);

        return response($this->pdfService->render($raporModel), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rapor-mingguan-'.$rapor.'.pdf"',
        ]);
    }

    public function settingShow(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->settingService->get()]);
    }

    public function settingUpdate(RaporSettingRequest $request): JsonResponse
    {
        $data = $this->settingService->update($request->validated(), (int) $request->user()->id);

        return response()->json(['data' => $data]);
    }
}
