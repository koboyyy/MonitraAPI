<?php

namespace App\Services\Laporan\Reports;

use App\Enums\Role;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Services\KehadiranService;
use App\Services\Laporan\Laporan;
use App\Services\SantriAccessService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\LazyCollection;

class Lp01Kehadiran implements Laporan
{
    public function __construct(
        private KehadiranService $kehadiranService,
        private SantriAccessService $santriAccessService,
    ) {}

    public function kode(): string
    {
        return 'LP-01';
    }

    public function judul(): string
    {
        return 'Laporan Rekap Kehadiran';
    }

    public function peranDiizinkan(): array
    {
        return [
            Role::Pimpinan,
            Role::Admin,
            Role::KepalaPengasuhan,
            Role::Ustadz,
        ];
    }

    public function aturanFilter(): array
    {
        return [
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'nullable', 'integer', 'exists:asramas,id'],
            'santri_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'jenis_kegiatan_id' => ['sometimes', 'nullable', 'integer', 'exists:jenis_kegiatan,id'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'kelas_id', 'asrama_id', 'santri_id', 'jenis_kegiatan_id'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'kelas', 'label' => 'Kelas', 'tipe' => 'teks'],
            ['key' => 'hadir', 'label' => 'Hadir', 'tipe' => 'angka'],
            ['key' => 'terlambat', 'label' => 'Terlambat', 'tipe' => 'angka'],
            ['key' => 'izin', 'label' => 'Izin', 'tipe' => 'angka'],
            ['key' => 'sakit', 'label' => 'Sakit', 'tipe' => 'angka'],
            ['key' => 'alpa', 'label' => 'Alpa', 'tipe' => 'angka'],
            ['key' => 'total_sesi', 'label' => 'Total Sesi', 'tipe' => 'angka'],
            ['key' => 'total_menit_terlambat', 'label' => 'Menit Terlambat', 'tipe' => 'angka'],
            ['key' => 'persen_hadir', 'label' => 'Persen Hadir', 'tipe' => 'persen'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        $rows = $this->resolveRows($filter, $user);

        return LazyCollection::make($rows);
    }

    public function total(array $filter, User $user): array
    {
        $rows = $this->resolveRows($filter, $user);

        $hadir = 0;
        $terlambat = 0;
        $izin = 0;
        $sakit = 0;
        $alpa = 0;
        $totalSesi = 0;
        $totalMenit = 0;

        foreach ($rows as $row) {
            $hadir += $row['hadir'];
            $terlambat += $row['terlambat'];
            $izin += $row['izin'];
            $sakit += $row['sakit'];
            $alpa += $row['alpa'];
            $totalSesi += $row['total_sesi'];
            $totalMenit += $row['total_menit_terlambat'];
        }

        return [
            'hadir' => $hadir,
            'terlambat' => $terlambat,
            'izin' => $izin,
            'sakit' => $sakit,
            'alpa' => $alpa,
            'total_sesi' => $totalSesi,
            'total_menit_terlambat' => $totalMenit,
            'persen_hadir' => $this->kehadiranService->calculatePercentHadir($hadir, $terlambat, $totalSesi),
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<array<string, mixed>>
     */
    private function resolveRows(array $filter, User $user): array
    {
        if (isset($filter['santri_id'])
            && ! $this->santriAccessService->santriScope($user)->whereKey((int) $filter['santri_id'])->exists()) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [(int) $filter['santri_id']]);
        }

        $rekap = $this->kehadiranService->rekap($filter, $user);
        if ($rekap === []) {
            return [];
        }

        $hasAnyAttendance = false;
        foreach ($rekap as $row) {
            if ((int) $row['total_sesi_dicatat'] > 0) {
                $hasAnyAttendance = true;
                break;
            }
        }

        if (! $hasAnyAttendance) {
            return [];
        }

        $santriIds = array_column($rekap, 'santri_id');
        $kelasIds = array_values(array_unique(array_filter(array_column($rekap, 'kelas_id'))));

        $statusById = Santri::query()
            ->whereIn('id', $santriIds)
            ->pluck('status', 'id');

        $kelasById = $kelasIds === []
            ? collect()
            : Kelas::query()->whereIn('id', $kelasIds)->pluck('nama', 'id');

        $result = [];
        foreach ($rekap as $row) {
            $santriId = (int) $row['santri_id'];
            $totalSesi = (int) $row['total_sesi_dicatat'];
            $status = $statusById->get($santriId);
            $statusVal = $status instanceof StatusSantri ? $status->value : (string) $status;

            if ($statusVal !== StatusSantri::Aktif->value && $totalSesi === 0) {
                continue;
            }

            $result[] = [
                'nis' => $row['nis'],
                'nama' => $row['nama'],
                'kelas' => $row['kelas_id'] !== null ? ($kelasById->get($row['kelas_id']) ?? '-') : '-',
                'hadir' => (int) $row['hadir'],
                'terlambat' => (int) $row['terlambat'],
                'izin' => (int) $row['izin'],
                'sakit' => (int) $row['sakit'],
                'alpa' => (int) $row['alpa'],
                'total_sesi' => $totalSesi,
                'total_menit_terlambat' => (int) $row['total_menit_terlambat'],
                'persen_hadir' => $row['persen_hadir'],
            ];
        }

        return $result;
    }
}
