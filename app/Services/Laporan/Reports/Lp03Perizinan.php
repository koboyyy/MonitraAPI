<?php

namespace App\Services\Laporan\Reports;

use App\Enums\JenisPerizinan;
use App\Enums\Role;
use App\Enums\StatusPerizinan;
use App\Models\User;
use App\Services\Laporan\Laporan;
use App\Services\PerizinanService;
use Illuminate\Validation\Rule;

class Lp03Perizinan implements Laporan
{
    public function __construct(
        private PerizinanService $perizinanService,
    ) {}

    public function kode(): string
    {
        return 'LP-03';
    }

    public function judul(): string
    {
        return 'Laporan Rekap Perizinan';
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
            'status' => ['sometimes', 'nullable', Rule::enum(StatusPerizinan::class)],
            'jenis' => ['sometimes', 'nullable', Rule::enum(JenisPerizinan::class)],
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'status', 'jenis', 'kelas_id'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'jenis', 'label' => 'Jenis Izin', 'tipe' => 'teks'],
            ['key' => 'mulai_pada', 'label' => 'Mulai Pada', 'tipe' => 'teks'],
            ['key' => 'selesai_pada', 'label' => 'Selesai Pada', 'tipe' => 'teks'],
            ['key' => 'diajukan_oleh', 'label' => 'Diajukan Oleh', 'tipe' => 'teks'],
            ['key' => 'status', 'label' => 'Status', 'tipe' => 'teks'],
            ['key' => 'realisasi', 'label' => 'Realisasi', 'tipe' => 'teks'],
            ['key' => 'terlambat_menit', 'label' => 'Terlambat (Menit)', 'tipe' => 'angka'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        return $this->perizinanService->rekapLaporan($filter, $user);
    }

    public function total(array $filter, User $user): array
    {
        return $this->perizinanService->rekapTotalLaporan($filter, $user);
    }
}
