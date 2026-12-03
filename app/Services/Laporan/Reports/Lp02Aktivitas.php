<?php

namespace App\Services\Laporan\Reports;

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\User;
use App\Services\AktivitasService;
use App\Services\Laporan\Laporan;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;

class Lp02Aktivitas implements Laporan
{
    public function __construct(
        private AktivitasService $aktivitasService,
    ) {}

    public function kode(): string
    {
        return 'LP-02';
    }

    public function judul(): string
    {
        return 'Laporan Rekap Aktivitas dan Tahfidz';
    }

    public function peranDiizinkan(): array
    {
        return [
            Role::Pimpinan,
            Role::Admin,
            Role::Ustadz,
        ];
    }

    public function aturanFilter(): array
    {
        return [
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
            'santri_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'kategori' => ['sometimes', 'nullable', Rule::enum(KategoriKegiatan::class)],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'kelas_id', 'santri_id', 'kategori'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'kelas', 'label' => 'Kelas', 'tipe' => 'teks'],
            ['key' => 'ibadah', 'label' => 'Ibadah', 'tipe' => 'angka'],
            ['key' => 'belajar', 'label' => 'Belajar', 'tipe' => 'angka'],
            ['key' => 'tahfidz', 'label' => 'Tahfidz', 'tipe' => 'angka'],
            ['key' => 'piket', 'label' => 'Piket', 'tipe' => 'angka'],
            ['key' => 'ekskul', 'label' => 'Ekskul', 'tipe' => 'angka'],
            ['key' => 'lainnya', 'label' => 'Lainnya', 'tipe' => 'angka'],
            ['key' => 'total_aktivitas', 'label' => 'Total Aktivitas', 'tipe' => 'angka'],
            ['key' => 'jumlah_setoran_tahfidz', 'label' => 'Setoran Tahfidz', 'tipe' => 'angka'],
            ['key' => 'total_ayat', 'label' => 'Total Ayat', 'tipe' => 'angka'],
            ['key' => 'rata_nilai_tahfidz', 'label' => 'Rata Nilai Tahfidz', 'tipe' => 'angka'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        $rekap = $this->aktivitasService->rekapLaporan($filter, $user);

        return LazyCollection::make($rekap['baris']);
    }

    public function total(array $filter, User $user): array
    {
        $rekap = $this->aktivitasService->rekapLaporan($filter, $user);

        return $rekap['total'];
    }
}
