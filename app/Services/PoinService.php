<?php

namespace App\Services;

use App\Enums\KategoriPelanggaran;
use App\Enums\StatusSantri;
use App\Models\AmbangPoin;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PoinService
{
    public function __construct(private SantriAccessService $santriAccessService) {}

    public function resolveTahunAjaran(?int $tahunAjaran = null): int
    {
        if ($tahunAjaran !== null) {
            return $tahunAjaran;
        }

        $mulaiBulan = (int) config('pesantren.tahun_ajaran_mulai_bulan', 7);
        $mulaiTanggal = (int) config('pesantren.tahun_ajaran_tanggal_mulai', 1);
        $now = Carbon::now('Asia/Jakarta');
        $startOfCurrentYear = Carbon::create($now->year, $mulaiBulan, $mulaiTanggal, 0, 0, 0, 'Asia/Jakarta');

        return $now->lt($startOfCurrentYear) ? $now->year - 1 : $now->year;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodeTahunAjaran(?int $tahunAjaran = null): array
    {
        $mulaiBulan = (int) config('pesantren.tahun_ajaran_mulai_bulan', 7);
        $mulaiTanggal = (int) config('pesantren.tahun_ajaran_tanggal_mulai', 1);
        $tahun = $this->resolveTahunAjaran($tahunAjaran);

        $mulai = Carbon::create($tahun, $mulaiBulan, $mulaiTanggal, 0, 0, 0, 'Asia/Jakarta');
        $selesai = $mulai->copy()->addYear()->subDay()->endOfDay();

        return [$mulai, $selesai];
    }

    public function totalPoin(int $santriId, ?int $tahunAjaran = null): int
    {
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);

        return (int) Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->sum('poin');
    }

    public function jumlahPelanggaran(int $santriId, ?int $tahunAjaran = null): int
    {
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);

        return (int) Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->count();
    }

    /**
     * @param  array<int, int|string>  $santriIds
     * @return array<int, int>
     */
    public function totalPoinBanyak(array $santriIds, ?int $tahunAjaran = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $santriIds)));
        if ($ids === []) {
            return [];
        }

        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);

        $rows = Pelanggaran::query()
            ->whereIn('santri_id', $ids)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->groupBy('santri_id')
            ->selectRaw('santri_id, SUM(poin) as total_poin')
            ->get();

        $result = array_fill_keys($ids, 0);
        foreach ($rows as $row) {
            $result[(int) $row->santri_id] = (int) $row->total_poin;
        }

        return $result;
    }

    public function totalPoinRentang(
        int $santriId,
        Carbon $dari,
        Carbon $sampai,
        ?KategoriPelanggaran $kategori = null,
    ): int {
        $totals = $this->totalPoinRentangBanyak([$santriId], $dari, $sampai, $kategori);

        return $totals[$santriId] ?? 0;
    }

    /**
     * @param  array<int, int|string>  $santriIds
     * @return array<int, int>
     */
    public function totalPoinRentangBanyak(
        array $santriIds,
        Carbon $dari,
        Carbon $sampai,
        ?KategoriPelanggaran $kategori = null,
    ): array {
        $ids = array_values(array_unique(array_map('intval', $santriIds)));
        if ($ids === []) {
            return [];
        }

        $rows = Pelanggaran::query()
            ->join('jenis_pelanggaran', 'jenis_pelanggaran.id', '=', 'pelanggaran.jenis_pelanggaran_id')
            ->whereIn('pelanggaran.santri_id', $ids)
            ->whereDate('pelanggaran.tanggal', '>=', $dari->toDateString())
            ->whereDate('pelanggaran.tanggal', '<=', $sampai->toDateString())
            ->when($kategori !== null, fn (Builder $query) => $query->where('jenis_pelanggaran.kategori', $kategori->value))
            ->groupBy('pelanggaran.santri_id')
            ->selectRaw('pelanggaran.santri_id, COALESCE(SUM(pelanggaran.poin), 0) as total_poin')
            ->get();

        $result = array_fill_keys($ids, 0);
        foreach ($rows as $row) {
            $result[(int) $row->santri_id] = (int) $row->total_poin;
        }

        return $result;
    }

    public function ambangTercapai(int $totalPoin): ?AmbangPoin
    {
        return AmbangPoin::query()
            ->where('poin_min', '<=', $totalPoin)
            ->orderByDesc('poin_min')
            ->first();
    }

    public function perluPembinaan(int $santriId, ?int $tahunAjaran = null): bool
    {
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);

        $terakhir = Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first(['tanggal']);

        if ($terakhir === null || $this->ambangTercapai($this->totalPoin($santriId, $tahunAjaran)) === null) {
            return false;
        }

        return ! Pembinaan::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $terakhir->tanggal->toDateString())
            ->exists();
    }

    /**
     * @return array{
     *     santri_id: int,
     *     tahun_ajaran: int,
     *     periode: array{mulai: string, selesai: string},
     *     total_poin: int,
     *     jumlah_pelanggaran: int,
     *     ambang_tercapai: ?AmbangPoin,
     *     tindakan_disarankan: ?string,
     *     perlu_pembinaan: bool,
     * }
     */
    public function ringkasanSantri(int $santriId, ?int $tahunAjaran = null): array
    {
        $tahun = $this->resolveTahunAjaran($tahunAjaran);
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahun);

        $aggregate = Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->selectRaw('COUNT(*) as jumlah_pelanggaran, COALESCE(SUM(poin), 0) as total_poin, MAX(tanggal) as max_tanggal')
            ->first();

        $totalPoin = (int) ($aggregate?->total_poin ?? 0);
        $jumlahPelanggaran = (int) ($aggregate?->jumlah_pelanggaran ?? 0);
        $maxTanggal = $aggregate?->max_tanggal;
        $ambang = $this->ambangTercapai($totalPoin);

        $perluPembinaan = false;
        if ($ambang !== null && $maxTanggal !== null) {
            $lastViolationDate = substr((string) $maxTanggal, 0, 10);
            $perluPembinaan = ! Pembinaan::query()
                ->where('santri_id', $santriId)
                ->whereDate('tanggal', '>=', $lastViolationDate)
                ->exists();
        }

        return [
            'santri_id' => $santriId,
            'tahun_ajaran' => $tahun,
            'periode' => [
                'mulai' => $mulai->toDateString(),
                'selesai' => $selesai->toDateString(),
            ],
            'total_poin' => $totalPoin,
            'jumlah_pelanggaran' => $jumlahPelanggaran,
            'ambang_tercapai' => $ambang,
            'tindakan_disarankan' => $ambang?->tindakan_disarankan,
            'perlu_pembinaan' => $perluPembinaan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ringkasanSantriPeriode(int $santriId, Carbon $dari, Carbon $sampai): array
    {
        $tahunAjaranSummary = $this->ringkasanSantri($santriId);
        $poinPeriode = $this->totalPoinRentang($santriId, $dari, $sampai);

        $kategoriCounts = Pelanggaran::query()
            ->join('jenis_pelanggaran', 'jenis_pelanggaran.id', '=', 'pelanggaran.jenis_pelanggaran_id')
            ->where('pelanggaran.santri_id', $santriId)
            ->whereDate('pelanggaran.tanggal', '>=', $dari->toDateString())
            ->whereDate('pelanggaran.tanggal', '<=', $sampai->toDateString())
            ->groupBy('jenis_pelanggaran.kategori')
            ->select('jenis_pelanggaran.kategori')
            ->selectRaw('COUNT(*) as total')
            ->pluck('total', 'jenis_pelanggaran.kategori');

        $ringan = (int) ($kategoriCounts->get(KategoriPelanggaran::Ringan->value) ?? 0);
        $sedang = (int) ($kategoriCounts->get(KategoriPelanggaran::Sedang->value) ?? 0);
        $berat = (int) ($kategoriCounts->get(KategoriPelanggaran::Berat->value) ?? 0);

        $pembinaanRows = Pembinaan::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $dari->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['id', 'jenis', 'tanggal', 'status']);

        return [
            'ringan' => $ringan,
            'sedang' => $sedang,
            'berat' => $berat,
            'jumlah_pelanggaran_periode' => $ringan + $sedang + $berat,
            'poin_periode' => $poinPeriode,
            'total_poin_tahun_ajaran' => $tahunAjaranSummary['total_poin'],
            'perlu_pembinaan' => $tahunAjaranSummary['perlu_pembinaan'],
            'tindakan_disarankan' => $tahunAjaranSummary['tindakan_disarankan'],
            'jumlah_pembinaan' => $pembinaanRows->count(),
            'status_terakhir_pembinaan' => $pembinaanRows->first()?->status?->value,
            'daftar_pembinaan' => $pembinaanRows->map(fn (Pembinaan $item): array => [
                'jenis' => $item->jenis->value,
                'tanggal' => $item->tanggal?->toDateString(),
                'status' => $item->status->value,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{
     *     santri: Santri,
     *     total_poin: int,
     *     ambang_tercapai: AmbangPoin,
     *     tindakan_disarankan: string,
     *     pelanggaran_terakhir: Pelanggaran,
     * }>
     */
    public function daftarPerluPembinaan(
        User $user,
        ?int $kelasId = null,
        ?int $asramaId = null,
        ?int $tahunAjaran = null,
    ): array {
        $ambangs = AmbangPoin::query()->orderByDesc('poin_min')->get();
        if ($ambangs->isEmpty()) {
            return [];
        }

        $scope = $this->santriAccessService->santriScope($user)
            ->where('status', StatusSantri::Aktif)
            ->when($kelasId !== null, fn (Builder $q) => $q->where('kelas_id', $kelasId))
            ->when($asramaId !== null, fn (Builder $q) => $q->where('asrama_id', $asramaId));

        $santris = $scope->with(['kelas:id,nama', 'asrama:id,nama'])
            ->orderBy('nama')
            ->get(['id', 'nama', 'nis', 'kelas_id', 'asrama_id']);

        if ($santris->isEmpty()) {
            return [];
        }

        $ids = $santris->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $totals = $this->totalPoinBanyak($ids, $tahunAjaran);
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);

        $pelanggaranDates = Pelanggaran::query()
            ->whereIn('santri_id', $ids)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->groupBy('santri_id')
            ->selectRaw('santri_id, MAX(tanggal) as max_tanggal')
            ->get()
            ->keyBy('santri_id');

        $pembinaanDates = Pembinaan::query()
            ->whereIn('santri_id', $ids)
            ->groupBy('santri_id')
            ->selectRaw('santri_id, MAX(tanggal) as max_tanggal')
            ->get()
            ->keyBy('santri_id');

        $flaggedEntries = [];
        $flaggedIds = [];

        foreach ($santris as $santri) {
            $santriId = (int) $santri->id;
            $total = $totals[$santriId] ?? 0;
            $ambang = $ambangs->first(fn (AmbangPoin $item): bool => $item->poin_min <= $total);
            $pelAgg = $pelanggaranDates->get($santriId);

            if ($ambang === null || $pelAgg === null) {
                continue;
            }

            $lastViolationDate = substr((string) $pelAgg->max_tanggal, 0, 10);
            $pemAgg = $pembinaanDates->get($santriId);

            if ($pemAgg !== null && substr((string) $pemAgg->max_tanggal, 0, 10) >= $lastViolationDate) {
                continue;
            }

            $flaggedIds[] = $santriId;
            $flaggedEntries[] = [
                'santri' => $santri,
                'total_poin' => $total,
                'ambang_tercapai' => $ambang,
            ];
        }

        if ($flaggedIds === []) {
            return [];
        }

        $latestViolations = Pelanggaran::query()
            ->with(['jenisPelanggaran:id,nama,kategori'])
            ->whereIn('santri_id', $flaggedIds)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['id', 'santri_id', 'jenis_pelanggaran_id', 'tanggal', 'poin'])
            ->unique('santri_id')
            ->keyBy('santri_id');

        $result = [];
        foreach ($flaggedEntries as $entry) {
            $santriId = (int) $entry['santri']->id;
            $terakhir = $latestViolations->get($santriId);

            if ($terakhir === null) {
                continue;
            }

            $result[] = [
                'santri' => $entry['santri'],
                'total_poin' => $entry['total_poin'],
                'ambang_tercapai' => $entry['ambang_tercapai'],
                'tindakan_disarankan' => $entry['ambang_tercapai']->tindakan_disarankan,
                'pelanggaran_terakhir' => $terakhir,
            ];
        }

        return $result;
    }
}
