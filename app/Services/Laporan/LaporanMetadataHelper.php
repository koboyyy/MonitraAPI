<?php

namespace App\Services\Laporan;

use Illuminate\Support\Carbon;

class LaporanMetadataHelper
{
    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function buildKop(Laporan $laporan, array $filter, string $printedBy): array
    {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
        $now = Carbon::now($zona);

        $periodeTeks = isset($filter['per_tanggal'])
            ? 'Per Tanggal '.$this->formatTanggal((string) $filter['per_tanggal'])
            : $this->formatTanggal((string) $filter['dari']).' s/d '.$this->formatTanggal((string) $filter['sampai']);

        return [
            'nama_pondok' => (string) config('pesantren.nama_pondok', config('app.pondok_name', 'Pondok Pesantren')),
            'alamat' => (string) config('pesantren.alamat', ''),
            'logo_path' => config('pesantren.logo_path'),
            'kode' => $laporan->kode(),
            'judul' => $laporan->judul(),
            'periode_teks' => $periodeTeks,
            'filter_teks' => $this->formatActiveFilter($filter),
            'tanggal_cetak' => $now->format('d/m/Y H:i').' WIB',
            'dicetak_oleh' => $printedBy,
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function activeFilter(array $filter): array
    {
        $clean = [];
        foreach ($filter as $key => $value) {
            if ($value !== null && $value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{dari: string, sampai: string, per_tanggal?: string}
     */
    public function resolvePeriode(array $filter): array
    {
        if (isset($filter['per_tanggal'])) {
            $perTanggal = (string) $filter['per_tanggal'];

            return [
                'dari' => $perTanggal,
                'sampai' => $perTanggal,
                'per_tanggal' => $perTanggal,
            ];
        }

        return [
            'dari' => (string) $filter['dari'],
            'sampai' => (string) $filter['sampai'],
        ];
    }

    /**
     * @param  list<array{key: string, label: string, tipe: string}>  $kolom
     * @param  array<string, mixed>  $total
     * @return array<string, mixed>
     */
    public function mapTotalRow(array $kolom, array $total): array
    {
        $aliases = [
            'sisa' => 'total_sisa',
            'terlambat_hari' => 'total_terlambat_hari',
        ];

        $mapped = [];
        foreach ($kolom as $index => $col) {
            $key = $col['key'];
            if ($index === 0) {
                $mapped[$key] = 'TOTAL';

                continue;
            }

            if (array_key_exists($key, $total)) {
                $mapped[$key] = $total[$key];
            } elseif (isset($aliases[$key]) && array_key_exists($aliases[$key], $total)) {
                $mapped[$key] = $total[$aliases[$key]];
            } else {
                $mapped[$key] = null;
            }
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $total
     * @return list<array{label: string, nilai: string}>
     */
    public function buildSummaryLines(Laporan $laporan, array $total): array
    {
        $lines = [];
        $kode = $laporan->kode();

        if ($kode === 'LP-03') {
            $lines[] = ['label' => 'Jumlah Izin', 'nilai' => (string) ($total['jumlah_izin'] ?? 0)];
            $lines[] = ['label' => 'Total Hari Terlambat', 'nilai' => (string) ($total['total_terlambat_hari'] ?? 0)];
            foreach (['diajukan', 'disetujui', 'ditolak', 'sedang_izin', 'kembali', 'terlambat_kembali', 'dibatalkan'] as $status) {
                if (isset($total[$status])) {
                    $lines[] = ['label' => 'Status '.str_replace('_', ' ', $status), 'nilai' => (string) $total[$status]];
                }
            }
        } elseif ($kode === 'LP-05') {
            foreach (($total['per_metode'] ?? []) as $metode => $nominal) {
                $lines[] = ['label' => 'Metode '.ucfirst((string) $metode), 'nilai' => $this->formatUang((int) $nominal)];
            }
            foreach (($total['per_jenis_tagihan'] ?? []) as $item) {
                $lines[] = ['label' => 'Jenis '.$item['nama'], 'nilai' => $this->formatUang((int) $item['total'])];
            }
        } elseif ($kode === 'LP-06') {
            $lines[] = ['label' => 'Jumlah Tagihan Menunggak', 'nilai' => (string) ($total['jumlah_tagihan'] ?? 0)];
            $lines[] = ['label' => 'Jumlah Santri Menunggak', 'nilai' => (string) ($total['jumlah_santri_menunggak'] ?? 0)];
            $lines[] = ['label' => 'Total Sisa Tunggakan', 'nilai' => $this->formatUang((int) ($total['total_sisa'] ?? 0))];
        } elseif ($kode === 'LP-07') {
            $lines[] = ['label' => 'Total Setor', 'nilai' => $this->formatUang((int) ($total['total_setor'] ?? 0))];
            $lines[] = ['label' => 'Total Tarik', 'nilai' => $this->formatUang((int) ($total['total_tarik'] ?? 0))];
            $lines[] = ['label' => 'Selisih', 'nilai' => $this->formatUang((int) ($total['selisih'] ?? 0))];
        }

        return $lines;
    }

    public function formatCellDisplay(mixed $value, string $tipe): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return match ($tipe) {
            'uang' => $this->formatUang((int) $value),
            'tanggal' => $this->formatTanggal((string) $value),
            'persen' => number_format((float) $value, 1, ',', '.').'%',
            'angka' => is_float($value) || str_contains((string) $value, '.')
                ? number_format((float) $value, 1, ',', '.')
                : number_format((int) $value, 0, ',', '.'),
            default => (string) $value,
        };
    }

    public function formatUang(int $nominal): string
    {
        $prefix = $nominal < 0 ? '-Rp ' : 'Rp ';

        return $prefix.number_format(abs($nominal), 0, ',', '.');
    }

    public function formatTanggal(string $date): string
    {
        try {
            return Carbon::parse($date)->format('d/m/Y');
        } catch (\Throwable) {
            return $date;
        }
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function formatActiveFilter(array $filter): string
    {
        $ignored = ['dari', 'sampai'];
        $parts = [];

        foreach ($filter as $key => $value) {
            if (in_array($key, $ignored, true) || $value === null || $value === '') {
                continue;
            }
            $parts[] = "{$key}: {$value}";
        }

        return $parts === [] ? 'Semua data' : implode(', ', $parts);
    }
}
