<?php

namespace App\Services\Laporan\Reports;

use App\Enums\Role;
use App\Models\User;
use App\Services\Dashboard\RingkasanSantriService;
use App\Services\Laporan\Laporan;
use App\Services\Laporan\LaporanMetadataHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

class Lp08RingkasanSantri implements Laporan
{
    public function __construct(
        private RingkasanSantriService $ringkasanSantriService,
        private LaporanMetadataHelper $helper,
    ) {}

    public function kode(): string
    {
        return 'LP-08';
    }

    public function judul(): string
    {
        return 'Ringkasan Perkembangan Santri';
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
            'santri_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['santri_id', 'dari', 'sampai'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'bagian', 'label' => 'Bagian', 'tipe' => 'teks'],
            ['key' => 'indikator', 'label' => 'Indikator', 'tipe' => 'teks'],
            ['key' => 'nilai', 'label' => 'Nilai', 'tipe' => 'teks'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        $data = $this->total($filter, $user);

        return LazyCollection::make($this->buildRows($data));
    }

    public function barisUntukWali(array $filter, User $waliUser): iterable
    {
        $data = $this->totalUntukWali($filter, $waliUser);

        return LazyCollection::make($this->buildRows($data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function buildRows(array $data): array
    {
        $rows = [
            ['bagian' => 'Profil', 'indikator' => 'NIS / Nama', 'nilai' => $data['profil']['nis'].' - '.$data['profil']['nama']],
            ['bagian' => 'Profil', 'indikator' => 'Kelas / Asrama', 'nilai' => $data['profil']['kelas'].' / '.$data['profil']['asrama']],
            ['bagian' => 'Kehadiran', 'indikator' => 'Hadir / Terlambat / Alpa / Total Sesi', 'nilai' => "{$data['kehadiran']['hadir']} / {$data['kehadiran']['terlambat']} / {$data['kehadiran']['alpa']} / {$data['kehadiran']['total_sesi_dicatat']}"],
            ['bagian' => 'Kehadiran', 'indikator' => 'Persen Hadir', 'nilai' => $this->helper->formatCellDisplay($data['kehadiran']['persen_hadir'], 'persen')],
            ['bagian' => 'Aktivitas', 'indikator' => 'Total Aktivitas / Setoran Tahfidz / Total Ayat', 'nilai' => "{$data['aktivitas']['total_aktivitas']} / {$data['aktivitas']['jumlah_setoran_tahfidz']} / {$data['aktivitas']['total_ayat']}"],
            ['bagian' => 'Perizinan', 'indikator' => 'Jumlah Izin / Hari Terlambat', 'nilai' => "{$data['perizinan']['jumlah_izin']} / {$data['perizinan']['total_terlambat_hari']}"],
            ['bagian' => 'Kedisiplinan', 'indikator' => 'Poin Periode / Tahun Ajaran', 'nilai' => "{$data['pelanggaran']['poin_periode']} / {$data['pelanggaran']['total_poin_tahun_ajaran']}"],
            ['bagian' => 'Kedisiplinan', 'indikator' => 'Pembinaan / Status Terakhir', 'nilai' => "{$data['pelanggaran']['jumlah_pembinaan']} / ".($data['pelanggaran']['status_terakhir_pembinaan'] ?? '-')],
            ['bagian' => 'Keuangan', 'indikator' => 'Tunggakan', 'nilai' => $this->helper->formatUang((int) $data['keuangan']['tunggakan']['total_sisa'])],
            ['bagian' => 'Keuangan', 'indikator' => 'Saldo Uang Saku', 'nilai' => $this->helper->formatUang((int) $data['keuangan']['saldo_uang_saku'])],
        ];

        return $rows;
    }

    public function total(array $filter, User $user): array
    {
        [$dari, $sampai] = $this->resolveDates($filter);

        return $this->ringkasanSantriService->bangunPeriodeUntukPengurus(
            (int) $filter['santri_id'],
            $dari,
            $sampai,
            $user,
        );
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function totalUntukWali(array $filter, User $waliUser): array
    {
        [$dari, $sampai] = $this->resolveDates($filter);

        return $this->ringkasanSantriService->bangunPeriodeUntukWali(
            (int) $filter['santri_id'],
            $dari,
            $sampai,
            $waliUser,
        );
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveDates(array $filter): array
    {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');

        return [
            Carbon::createFromFormat('Y-m-d', (string) $filter['dari'], $zona)->startOfDay(),
            Carbon::createFromFormat('Y-m-d', (string) $filter['sampai'], $zona)->endOfDay(),
        ];
    }
}
