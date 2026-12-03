<?php

namespace App\Services\Laporan\Reports;

use App\Enums\Role;
use App\Models\User;
use App\Services\Laporan\Laporan;
use App\Services\TagihanService;
use Illuminate\Support\Carbon;

class Lp06Tunggakan implements Laporan
{
    public function __construct(
        private TagihanService $tagihanService,
    ) {}

    public function kode(): string
    {
        return 'LP-06';
    }

    public function judul(): string
    {
        return 'Laporan Tunggakan';
    }

    public function peranDiizinkan(): array
    {
        return [
            Role::Pimpinan,
            Role::Admin,
            Role::Bendahara,
        ];
    }

    public function aturanFilter(): array
    {
        return [
            'per_tanggal' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
            'periode' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'jenis_tagihan_id' => ['sometimes', 'nullable', 'integer', 'exists:jenis_tagihan,id'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['per_tanggal', 'kelas_id', 'periode', 'jenis_tagihan_id'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'kelas', 'label' => 'Kelas', 'tipe' => 'teks'],
            ['key' => 'jenis', 'label' => 'Jenis Tagihan', 'tipe' => 'teks'],
            ['key' => 'periode', 'label' => 'Periode', 'tipe' => 'teks'],
            ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'tipe' => 'tanggal'],
            ['key' => 'nominal', 'label' => 'Nominal', 'tipe' => 'uang'],
            ['key' => 'sudah_dibayar', 'label' => 'Sudah Dibayar', 'tipe' => 'uang'],
            ['key' => 'sisa', 'label' => 'Sisa', 'tipe' => 'uang'],
            ['key' => 'hari_terlambat', 'label' => 'Terlambat (Hari)', 'tipe' => 'angka'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        $perTanggal = $this->resolvePerTanggal($filter);

        return $this->tagihanService->daftarTunggakanLaporan($filter, $perTanggal);
    }

    public function total(array $filter, User $user): array
    {
        $perTanggal = $this->resolvePerTanggal($filter);
        $ringkasan = $this->tagihanService->ringkasanTunggakan($perTanggal, $filter);
        $jumlahTagihan = $this->tagihanService->jumlahTunggakanLaporan($filter, $perTanggal);

        return [
            'total_sisa' => $ringkasan['total_tunggakan'],
            'jumlah_tagihan' => $jumlahTagihan,
            'jumlah_santri_menunggak' => $ringkasan['jumlah_santri_menunggak'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function resolvePerTanggal(array $filter): Carbon
    {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');

        if (isset($filter['per_tanggal']) && $filter['per_tanggal'] !== '') {
            return Carbon::createFromFormat('Y-m-d', (string) $filter['per_tanggal'], $zona)->startOfDay();
        }

        return Carbon::today($zona);
    }
}
