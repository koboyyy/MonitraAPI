<?php

namespace App\Services\Laporan\Reports;

use App\Enums\MetodePembayaran;
use App\Enums\Role;
use App\Models\User;
use App\Services\Laporan\Laporan;
use App\Services\PembayaranService;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;

class Lp05Penerimaan implements Laporan
{
    public function __construct(
        private PembayaranService $pembayaranService,
    ) {}

    public function kode(): string
    {
        return 'LP-05';
    }

    public function judul(): string
    {
        return 'Laporan Penerimaan Pembayaran';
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
            'kelompok' => ['sometimes', 'nullable', 'string', 'in:harian,bulanan'],
            'jenis_tagihan_id' => ['sometimes', 'nullable', 'integer', 'exists:jenis_tagihan,id'],
            'metode' => ['sometimes', 'nullable', Rule::enum(MetodePembayaran::class)],
        ];
    }

    public function parameterDidukung(): array
    {
        return ['dari', 'sampai', 'kelompok', 'jenis_tagihan_id', 'metode'];
    }

    public function kolom(array $filter = []): array
    {
        return [
            ['key' => 'periode_label', 'label' => 'Periode', 'tipe' => 'teks'],
            ['key' => 'jumlah_transaksi', 'label' => 'Jumlah Transaksi', 'tipe' => 'angka'],
            ['key' => 'total', 'label' => 'Total Penerimaan', 'tipe' => 'uang'],
        ];
    }

    public function baris(array $filter, User $user): iterable
    {
        $rekap = $this->compute($filter);

        return LazyCollection::make($rekap['baris']);
    }

    public function total(array $filter, User $user): array
    {
        $rekap = $this->compute($filter);

        return $rekap['total'];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private function compute(array $filter): array
    {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
        $dari = Carbon::createFromFormat('Y-m-d', (string) $filter['dari'], $zona)->startOfDay();
        $sampai = Carbon::createFromFormat('Y-m-d', (string) $filter['sampai'], $zona)->endOfDay();
        $kelompok = (string) ($filter['kelompok'] ?? 'harian');
        $jenisTagihanId = isset($filter['jenis_tagihan_id']) ? (int) $filter['jenis_tagihan_id'] : null;
        $metode = isset($filter['metode'])
            ? ($filter['metode'] instanceof MetodePembayaran
                ? $filter['metode']
                : MetodePembayaran::from((string) $filter['metode']))
            : null;

        return $this->pembayaranService->rekapPenerimaan(
            $dari,
            $sampai,
            $kelompok,
            $jenisTagihanId,
            $metode,
        );
    }
}
