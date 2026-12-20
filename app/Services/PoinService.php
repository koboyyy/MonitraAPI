<?php

namespace App\Services;

use App\Enums\KategoriPelanggaran;
use App\Enums\StatusSantri;
use App\Exceptions\ConflictException;
use App\Models\AmbangPoin;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\PenutupanPeringatan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PoinService
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private AuditService $auditService,
    ) {}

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
        $tahun = $this->resolveTahunAjaran($tahunAjaran);
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahunAjaran);
        $totalPoin = $this->totalPoin($santriId, $tahun);
        $ambang = $this->ambangTercapai($totalPoin);

        if ($ambang === null || $this->peringatanDitutup($santriId, $tahun, $totalPoin, $ambang)) {
            return false;
        }

        $terakhir = Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first(['tanggal']);

        if ($terakhir === null) {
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
     *     status_peringatan: string,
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
        $statusPeringatan = $this->statusPeringatan($santriId, $tahun, $totalPoin, $ambang);

        $perluPembinaan = false;
        if ($statusPeringatan === 'aktif' && $maxTanggal !== null) {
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
            'status_peringatan' => $statusPeringatan,
            'perlu_pembinaan' => $perluPembinaan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tutupPeringatan(
        int $santriId,
        ?int $tahunAjaran,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): array {
        $summary = $this->ringkasanSantri($santriId, $tahunAjaran);
        $ambang = $summary['ambang_tercapai'];

        if ($ambang === null) {
            throw new ConflictException('Tidak ada peringatan aktif karena poin belum mencapai ambang.');
        }

        $tahun = $summary['tahun_ajaran'];
        $totalPoin = $summary['total_poin'];

        DB::transaction(function () use ($santriId, $tahun, $totalPoin, $ambang, $actor, $ip, $userAgent): void {
            $record = PenutupanPeringatan::query()
                ->where('santri_id', $santriId)
                ->where('tahun_ajaran', $tahun)
                ->first();

            if ($record !== null
                && (int) $record->poin_snapshot === $totalPoin
                && $this->matchesAmbangSnapshot($record, $ambang)) {
                return;
            }

            $before = $record === null ? null : $this->penutupanSnapshot($record);
            $attributes = [
                'santri_id' => $santriId,
                'tahun_ajaran' => $tahun,
                'poin_snapshot' => $totalPoin,
                'ambang_poin_id' => $ambang->id,
                'poin_min_snapshot' => $ambang->poin_min,
                'tindakan_snapshot' => $ambang->tindakan_disarankan,
                'ditutup_oleh' => $actor->id,
                'ditutup_pada' => Carbon::now('Asia/Jakarta'),
            ];

            if ($record === null) {
                $record = PenutupanPeringatan::query()->create($attributes);
            } else {
                $record->update($attributes);
            }

            $this->auditService->log(
                $actor->id,
                'close',
                'status_peringatan',
                $record->id,
                $before,
                $this->penutupanSnapshot($record),
                $ip,
                $userAgent,
            );
        });

        return $this->ringkasanSantri($santriId, $tahun);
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
     *     status_peringatan: string,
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
        $tahun = $this->resolveTahunAjaran($tahunAjaran);
        [$mulai, $selesai] = $this->periodeTahunAjaran($tahun);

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

        $closures = PenutupanPeringatan::query()
            ->whereIn('santri_id', $ids)
            ->where('tahun_ajaran', $tahun)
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

            $statusPeringatan = $this->statusPeringatanFromRecord(
                $closures->get($santriId),
                $total,
                $ambang,
            );

            if ($statusPeringatan !== 'aktif') {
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
                'status_peringatan' => $statusPeringatan,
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
                'status_peringatan' => $entry['status_peringatan'],
            ];
        }

        return $result;
    }

    private function statusPeringatan(
        int $santriId,
        int $tahunAjaran,
        int $totalPoin,
        ?AmbangPoin $ambang,
    ): string {
        if ($ambang === null) {
            return 'tidak_aktif';
        }

        $closure = PenutupanPeringatan::query()
            ->where('santri_id', $santriId)
            ->where('tahun_ajaran', $tahunAjaran)
            ->first();

        return $this->statusPeringatanFromRecord($closure, $totalPoin, $ambang);
    }

    private function statusPeringatanFromRecord(
        ?PenutupanPeringatan $closure,
        int $totalPoin,
        AmbangPoin $ambang,
    ): string {
        return $closure !== null
            && (int) $closure->poin_snapshot === $totalPoin
            && $this->matchesAmbangSnapshot($closure, $ambang)
                ? 'ditutup'
                : 'aktif';
    }

    private function matchesAmbangSnapshot(PenutupanPeringatan $closure, AmbangPoin $ambang): bool
    {
        return (int) $closure->ambang_poin_id === (int) $ambang->id
            && (int) $closure->poin_min_snapshot === (int) $ambang->poin_min
            && $closure->tindakan_snapshot === $ambang->tindakan_disarankan;
    }

    /**
     * @return array<string, int|string|null>
     */
    private function penutupanSnapshot(PenutupanPeringatan $record): array
    {
        return [
            'id' => $record->id,
            'santri_id' => $record->santri_id,
            'tahun_ajaran' => $record->tahun_ajaran,
            'poin_snapshot' => $record->poin_snapshot,
            'ambang_poin_id' => $record->ambang_poin_id,
            'poin_min_snapshot' => $record->poin_min_snapshot,
            'tindakan_snapshot' => $record->tindakan_snapshot,
            'ditutup_oleh' => $record->ditutup_oleh,
            'ditutup_pada' => $record->ditutup_pada?->toIso8601String(),
            'status' => 'ditutup',
        ];
    }

    private function peringatanDitutup(
        int $santriId,
        int $tahunAjaran,
        int $totalPoin,
        AmbangPoin $ambang,
    ): bool {
        return $this->statusPeringatan($santriId, $tahunAjaran, $totalPoin, $ambang) === 'ditutup';
    }
}
