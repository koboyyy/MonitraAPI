<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PerluPembinaanIndexRequest;
use App\Http\Requests\SantriPoinRequest;
use App\Http\Resources\AmbangPoinResource;
use App\Http\Resources\PelanggaranResource;
use App\Http\Resources\PembinaanResource;
use App\Models\Pelanggaran;
use App\Services\PoinService;
use App\Services\RiwayatDisiplinService;
use App\Services\SantriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DisiplinController extends Controller
{
    public function __construct(
        private SantriService $santriService,
        private PoinService $poinService,
        private RiwayatDisiplinService $riwayatDisiplinService,
    ) {}

    public function santriPoin(SantriPoinRequest $request, int $santri): JsonResponse
    {
        $santriModel = $this->santriService->find($santri, $request->user());
        $tahunAjaran = $request->validated('tahun_ajaran');
        $summary = $this->poinService->ringkasanSantri(
            (int) $santriModel->id,
            $tahunAjaran !== null ? (int) $tahunAjaran : null,
        );

        return response()->json(['data' => $this->poinData($summary, $request)]);
    }

    public function tutupPeringatan(SantriPoinRequest $request, int $santri): JsonResponse
    {
        $santriModel = $this->santriService->find($santri, $request->user());
        $tahunAjaran = $request->validated('tahun_ajaran');
        $summary = $this->poinService->tutupPeringatan(
            (int) $santriModel->id,
            $tahunAjaran !== null ? (int) $tahunAjaran : null,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => $this->poinData($summary, $request)]);
    }

    public function riwayatDisiplin(Request $request, int $santri): JsonResponse
    {
        $santriModel = $this->santriService->find($santri, $request->user());
        $entries = $this->riwayatDisiplinService->list((int) $santriModel->id);

        $data = array_map(function (array $entry) use ($request): array {
            $resource = $entry['data'] instanceof Pelanggaran
                ? PelanggaranResource::make($entry['data'])->resolve($request)
                : PembinaanResource::make($entry['data'])->resolve($request);

            return [
                'jenis_entri' => $entry['jenis_entri'],
                'tanggal' => $entry['tanggal'],
                'data' => $resource,
            ];
        }, $entries);

        return response()->json(['data' => $data]);
    }

    public function perluPembinaan(PerluPembinaanIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $rows = $this->poinService->daftarPerluPembinaan(
            $request->user(),
            isset($filters['kelas_id']) ? (int) $filters['kelas_id'] : null,
            isset($filters['asrama_id']) ? (int) $filters['asrama_id'] : null,
            isset($filters['tahun_ajaran']) ? (int) $filters['tahun_ajaran'] : null,
        );

        $data = array_map(function (array $row) use ($request): array {
            $santri = $row['santri'];
            $terakhir = $row['pelanggaran_terakhir'];

            return [
                'santri' => [
                    'id' => $santri->id,
                    'nis' => $santri->nis,
                    'nama' => $santri->nama,
                    'kelas' => $santri->kelas === null ? null : [
                        'id' => $santri->kelas->id,
                        'nama' => $santri->kelas->nama,
                    ],
                    'asrama' => $santri->asrama === null ? null : [
                        'id' => $santri->asrama->id,
                        'nama' => $santri->asrama->nama,
                    ],
                ],
                'total_poin' => $row['total_poin'],
                'ambang_tercapai' => AmbangPoinResource::make($row['ambang_tercapai'])->resolve($request),
                'tindakan_disarankan' => $row['tindakan_disarankan'],
                'status_peringatan' => $row['status_peringatan'],
                'pelanggaran_terakhir' => [
                    'id' => $terakhir->id,
                    'tanggal' => $terakhir->tanggal?->toDateString(),
                    'poin' => $terakhir->poin,
                    'jenis_pelanggaran' => $terakhir->jenisPelanggaran === null ? null : [
                        'id' => $terakhir->jenisPelanggaran->id,
                        'nama' => $terakhir->jenisPelanggaran->nama,
                        'kategori' => $terakhir->jenisPelanggaran->kategori->value,
                    ],
                ],
            ];
        }, $rows);

        return response()->json(['data' => $data]);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function poinData(array $summary, Request $request): array
    {
        return [
            'santri_id' => $summary['santri_id'],
            'tahun_ajaran' => $summary['tahun_ajaran'],
            'periode' => $summary['periode'],
            'total_poin' => $summary['total_poin'],
            'jumlah_pelanggaran' => $summary['jumlah_pelanggaran'],
            'ambang_tercapai' => $summary['ambang_tercapai'] === null
                ? null
                : AmbangPoinResource::make($summary['ambang_tercapai'])->resolve($request),
            'tindakan_disarankan' => $summary['tindakan_disarankan'],
            'status_peringatan' => $summary['status_peringatan'],
            'perlu_pembinaan' => $summary['perlu_pembinaan'],
        ];
    }
}
