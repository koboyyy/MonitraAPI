<?php

namespace App\Services\Laporan\Reports;

use App\Enums\KategoriPelanggaran;
use App\Enums\Role;
use App\Models\Santri;
use App\Models\User;
use App\Services\Laporan\Laporan;
use App\Services\PelanggaranService;
use App\Services\PembinaanService;
use App\Services\PoinService;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;

class Lp04Disiplin implements Laporan
{
    public function __construct(
        private PelanggaranService $pelanggaranService,
        private PembinaanService $pembinaanService,
        private PoinService $poinService,
    ) {}

    public function kode(): string
    {
        return 'LP-04';
    }

    public function judul(): string
    {
        return 'Laporan Rekap Pelanggaran dan Pembinaan';
    }

    public function peranDiizinkan(): array
    {
        return [
            Role::Pimpinan,
            Role::Admin,
            Role::KepalaPengasuhan,
        ];
    }

    public function aturanFilter(): array
    {
        return [
            'kategori' => ['sometimes', 'nullable', Rule::enum(KategoriPelanggaran::class)],
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'kategori', 'kelas_id'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'kelas', 'label' => 'Kelas', 'tipe' => 'teks'],
            ['key' => 'ringan', 'label' => 'Ringan', 'tipe' => 'angka'],
            ['key' => 'sedang', 'label' => 'Sedang', 'tipe' => 'angka'],
            ['key' => 'berat', 'label' => 'Berat', 'tipe' => 'angka'],
            ['key' => 'total_pelanggaran', 'label' => 'Total Pelanggaran', 'tipe' => 'angka'],
            ['key' => 'poin_periode', 'label' => 'Poin Periode', 'tipe' => 'angka'],
            ['key' => 'total_poin_tahun_ajaran', 'label' => 'Poin Tahun Ajaran', 'tipe' => 'angka'],
            ['key' => 'jumlah_pembinaan', 'label' => 'Jumlah Pembinaan', 'tipe' => 'angka'],
            ['key' => 'status_terakhir_pembinaan', 'label' => 'Status Pembinaan', 'tipe' => 'teks'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        return LazyCollection::make($this->resolveData($filter, $user)['baris']);
    }

    public function total(array $filter, User $user): array
    {
        return $this->resolveData($filter, $user)['total'];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{baris: list<array<string, mixed>>, total: array<string, int>}
     */
    private function resolveData(array $filter, User $user): array
    {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
        $dari = Carbon::createFromFormat('Y-m-d', (string) $filter['dari'], $zona)->startOfDay();
        $sampai = Carbon::createFromFormat('Y-m-d', (string) $filter['sampai'], $zona)->endOfDay();
        $kelasId = isset($filter['kelas_id']) ? (int) $filter['kelas_id'] : null;
        $kategori = isset($filter['kategori'])
            ? ($filter['kategori'] instanceof KategoriPelanggaran
                ? $filter['kategori']
                : KategoriPelanggaran::from((string) $filter['kategori']))
            : null;

        $pelanggaranMap = $this->pelanggaranService->rekapPerSantriPeriode(
            $dari,
            $sampai,
            $user,
            $kelasId,
            $kategori,
        );
        $pembinaanMap = $this->pembinaanService->rekapPerSantriPeriode(
            $dari,
            $sampai,
            $user,
            $kelasId,
        );

        $santriIds = $kategori !== null
            ? array_keys($pelanggaranMap)
            : array_values(array_unique(array_merge(array_keys($pelanggaranMap), array_keys($pembinaanMap))));

        if ($santriIds === []) {
            return [
                'baris' => [],
                'total' => [
                    'ringan' => 0,
                    'sedang' => 0,
                    'berat' => 0,
                    'total_pelanggaran' => 0,
                    'poin_periode' => 0,
                    'jumlah_pembinaan' => 0,
                ],
            ];
        }

        $poinPeriodeMap = $this->poinService->totalPoinRentangBanyak($santriIds, $dari, $sampai, $kategori);
        $poinTahunAjaranMap = $this->poinService->totalPoinBanyak($santriIds);

        $santris = Santri::query()
            ->with('kelas:id,nama')
            ->whereIn('id', $santriIds)
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nis', 'nama', 'kelas_id']);

        $baris = [];
        $totals = [
            'ringan' => 0,
            'sedang' => 0,
            'berat' => 0,
            'total_pelanggaran' => 0,
            'poin_periode' => 0,
            'jumlah_pembinaan' => 0,
        ];

        foreach ($santris as $santri) {
            $id = (int) $santri->id;
            $pel = $pelanggaranMap[$id] ?? ['ringan' => 0, 'sedang' => 0, 'berat' => 0, 'total_pelanggaran' => 0];
            $pem = $pembinaanMap[$id] ?? ['jumlah_pembinaan' => 0, 'status_terakhir_pembinaan' => null];
            $poinPeriode = $poinPeriodeMap[$id] ?? 0;

            $totals['ringan'] += $pel['ringan'];
            $totals['sedang'] += $pel['sedang'];
            $totals['berat'] += $pel['berat'];
            $totals['total_pelanggaran'] += $pel['total_pelanggaran'];
            $totals['poin_periode'] += $poinPeriode;
            $totals['jumlah_pembinaan'] += $pem['jumlah_pembinaan'];

            $baris[] = [
                'nis' => $santri->nis,
                'nama' => $santri->nama,
                'kelas' => $santri->kelas?->nama ?? '-',
                'ringan' => $pel['ringan'],
                'sedang' => $pel['sedang'],
                'berat' => $pel['berat'],
                'total_pelanggaran' => $pel['total_pelanggaran'],
                'poin_periode' => $poinPeriode,
                'total_poin_tahun_ajaran' => $poinTahunAjaranMap[$id] ?? 0,
                'jumlah_pembinaan' => $pem['jumlah_pembinaan'],
                'status_terakhir_pembinaan' => $pem['status_terakhir_pembinaan'],
            ];
        }

        return [
            'baris' => $baris,
            'total' => $totals,
        ];
    }
}
