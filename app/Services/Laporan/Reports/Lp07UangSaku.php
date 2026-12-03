<?php

namespace App\Services\Laporan\Reports;

use App\Enums\Role;
use App\Models\User;
use App\Services\Laporan\Laporan;
use App\Services\Laporan\ValidatesReportFilter;
use App\Services\UangSakuService;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Validator;

class Lp07UangSaku implements Laporan, ValidatesReportFilter
{
    public function __construct(
        private UangSakuService $uangSakuService,
    ) {}

    public function kode(): string
    {
        return 'LP-07';
    }

    public function judul(): string
    {
        return 'Laporan Mutasi Uang Saku';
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
            'mode' => ['sometimes', 'nullable', 'string', 'in:ringkas,rinci'],
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
            'santri_id' => ['sometimes', 'nullable', 'integer', 'exists:santris,id'],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'mode', 'kelas_id', 'santri_id'];
    }

    public function validateFilter(array $input, Validator $validator): void
    {
        $mode = (string) ($input['mode'] ?? 'ringkas');

        if ($mode === 'rinci' && empty($input['santri_id']) && empty($input['kelas_id'])) {
            $validator->errors()->add(
                'santri_id',
                'Santri atau kelas wajib dipilih pada mode rinci.',
            );
        }
    }

    public function kolom(array $filter = []): array
    {
        if (($filter['mode'] ?? 'ringkas') === 'rinci') {
            return [
                ['key' => 'tanggal', 'label' => 'Tanggal', 'tipe' => 'tanggal'],
                ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
                ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
                ['key' => 'tipe', 'label' => 'Tipe', 'tipe' => 'teks'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'tipe' => 'uang'],
                ['key' => 'saldo_setelah', 'label' => 'Saldo Setelah', 'tipe' => 'uang'],
            ];
        }

        return [
            ['key' => 'nis', 'label' => 'NIS', 'tipe' => 'teks'],
            ['key' => 'nama', 'label' => 'Nama Santri', 'tipe' => 'teks'],
            ['key' => 'kelas', 'label' => 'Kelas', 'tipe' => 'teks'],
            ['key' => 'saldo_awal', 'label' => 'Saldo Awal', 'tipe' => 'uang'],
            ['key' => 'total_setor', 'label' => 'Total Setor', 'tipe' => 'uang'],
            ['key' => 'total_tarik', 'label' => 'Total Tarik', 'tipe' => 'uang'],
            ['key' => 'saldo_akhir', 'label' => 'Saldo Akhir', 'tipe' => 'uang'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        [$dari, $sampai] = $this->resolveDates($filter);

        if (($filter['mode'] ?? 'ringkas') === 'rinci') {
            return $this->uangSakuService->rekapRinciLaporan($filter, $dari, $sampai);
        }

        $rekap = $this->uangSakuService->rekapRingkasLaporan($filter, $dari, $sampai);

        return LazyCollection::make($rekap['baris']);
    }

    public function total(array $filter, User $user): array
    {
        [$dari, $sampai] = $this->resolveDates($filter);

        if (($filter['mode'] ?? 'ringkas') === 'rinci') {
            return $this->uangSakuService->totalRinciLaporan($filter, $dari, $sampai);
        }

        $rekap = $this->uangSakuService->rekapRingkasLaporan($filter, $dari, $sampai);

        return $rekap['total'];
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
