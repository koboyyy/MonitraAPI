<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\Laporan\LaporanFilterValidator;
use App\Services\Laporan\LaporanMetadataHelper;
use App\Services\Laporan\LaporanRegistry;
use App\Services\Laporan\LaporanRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanController extends Controller
{
    public function __construct(
        private LaporanRegistry $registry,
        private LaporanFilterValidator $filterValidator,
        private LaporanRenderer $renderer,
        private LaporanMetadataHelper $helper,
        private AuditService $auditService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->registry->untukPeran($request->user()),
        ]);
    }

    public function show(Request $request, string $kode): JsonResponse
    {
        $laporan = $this->registry->getAuthorized($kode, $request->user());
        $validated = $this->filterValidator->validate($laporan, $request->query(), $request->user(), false);

        return response()->json(
            $this->renderer->toJson(
                $laporan,
                $validated['filter'],
                $request->user(),
                $validated['page'],
                $validated['per_page'],
            ),
        );
    }

    public function export(Request $request, string $kode): Response|BinaryFileResponse
    {
        $laporan = $this->registry->getAuthorized($kode, $request->user());
        $validated = $this->filterValidator->validate($laporan, $request->query(), $request->user(), true);
        $format = (string) $validated['format'];
        $filter = $validated['filter'];

        if ($format === 'xlsx') {
            $result = $this->renderer->toXlsx($laporan, $filter, $request->user());

            $this->auditService->log(
                (int) $request->user()->id,
                'export',
                'laporan',
                $laporan->kode(),
                null,
                [
                    'kode' => $laporan->kode(),
                    'format' => 'xlsx',
                    'filter' => $this->helper->activeFilter($filter),
                    'jumlah_baris' => $result['jumlah_baris'],
                ],
                $request->ip(),
                $request->userAgent(),
            );

            return $result['response'];
        }

        $result = $this->renderer->toPdf($laporan, $filter, $request->user());

        $this->auditService->log(
            (int) $request->user()->id,
            'export',
            'laporan',
            $laporan->kode(),
            null,
            [
                'kode' => $laporan->kode(),
                'format' => 'pdf',
                'filter' => $this->helper->activeFilter($filter),
                'jumlah_baris' => $result['jumlah_baris'],
            ],
            $request->ip(),
            $request->userAgent(),
        );

        return response($result['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
        ]);
    }
}
