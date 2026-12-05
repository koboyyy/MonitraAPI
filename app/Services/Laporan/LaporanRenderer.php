<?php

namespace App\Services\Laporan;

use App\Exceptions\LaporanException;
use App\Exports\LaporanXlsxExport;
use App\Models\User;
use App\Services\Laporan\Reports\Lp08RingkasanSantri;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanRenderer
{
    public function __construct(
        private LaporanMetadataHelper $helper,
    ) {}

    /**
     * @param  array<string, mixed>  $filter
     * @return array{data: array<string, mixed>, meta: array{page: int, per_page: int, total: int}}
     */
    public function toJson(Laporan $laporan, array $filter, User $user, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        $pageRows = [];
        $totalRows = 0;

        foreach ($laporan->baris($filter, $user) as $row) {
            if ($totalRows >= $offset && count($pageRows) < $perPage) {
                $pageRows[] = $row;
            }
            $totalRows++;
        }

        $total = $laporan->total($filter, $user);

        return [
            'data' => [
                'kode' => $laporan->kode(),
                'judul' => $laporan->judul(),
                'periode' => $this->helper->resolvePeriode($filter),
                'filter' => $this->helper->activeFilter($filter),
                'kolom' => $laporan->kolom($filter),
                'baris' => $pageRows,
                'total' => $total,
                'jumlah_baris' => $totalRows,
            ],
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $totalRows,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{content: string, filename: string, jumlah_baris: int}
     */
    public function toPdf(Laporan $laporan, array $filter, User $user, bool $untukWali = false): array
    {
        if ($laporan instanceof Lp08RingkasanSantri && $untukWali) {
            $ringkasan = $laporan->totalUntukWali($filter, $user);
            $kop = $this->helper->buildKop($laporan, $filter, $user->name);
            $html = view('laporan.pdf.ringkasan-santri', [
                'kop' => $kop,
                'ringkasan' => $ringkasan,
                'untukWali' => true,
                'helper' => $this->helper,
            ])->render();

            return [
                'content' => Pdf::loadHTML($html, 'UTF-8')->setPaper('a4', 'portrait')->output(),
                'filename' => $this->buildFilename($laporan->kode(), $filter, 'pdf'),
                'jumlah_baris' => 10,
            ];
        }

        $maxBaris = (int) config('pesantren.laporan.max_baris_pdf', 5000);
        $rows = $this->collectRowsWithLimit($laporan, $filter, $user, $maxBaris, 'pdf');
        $jumlahBaris = count($rows);
        $total = $laporan->total($filter, $user);
        $kop = $this->helper->buildKop($laporan, $filter, $user->name);
        $kolom = $laporan->kolom($filter);

        if ($laporan instanceof Lp08RingkasanSantri) {
            $html = view('laporan.pdf.ringkasan-santri', [
                'kop' => $kop,
                'ringkasan' => $total,
                'untukWali' => false,
                'helper' => $this->helper,
            ])->render();

            $pdfBytes = Pdf::loadHTML($html, 'UTF-8')
                ->setPaper('a4', 'portrait')
                ->output();
        } else {
            $orientation = count($kolom) > 7 ? 'landscape' : 'portrait';
            $html = view('laporan.pdf.tabel', [
                'kop' => $kop,
                'kolom' => $kolom,
                'baris' => $rows,
                'totalRow' => $this->helper->mapTotalRow($kolom, $total),
                'summaryLines' => $this->helper->buildSummaryLines($laporan, $total),
                'helper' => $this->helper,
            ])->render();

            $pdfBytes = Pdf::loadHTML($html, 'UTF-8')
                ->setPaper('a4', $orientation)
                ->output();
        }

        return [
            'content' => $pdfBytes,
            'filename' => $this->buildFilename($laporan->kode(), $filter, 'pdf'),
            'jumlah_baris' => $jumlahBaris,
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{response: BinaryFileResponse, filename: string, jumlah_baris: int}
     */
    public function toXlsx(Laporan $laporan, array $filter, User $user, bool $untukWali = false): array
    {
        $maxBaris = (int) config('pesantren.laporan.max_baris_xlsx', 20000);
        if ($laporan instanceof Lp08RingkasanSantri) {
            $rows = $untukWali
                ? iterator_to_array($laporan->barisUntukWali($filter, $user))
                : iterator_to_array($laporan->baris($filter, $user));
            $jumlahBaris = count($rows);
            if ($jumlahBaris > $maxBaris) {
                throw LaporanException::laporanTerlaluBesar($jumlahBaris, $maxBaris, 'xlsx');
            }
            $total = $untukWali
                ? $laporan->totalUntukWali($filter, $user)
                : $laporan->total($filter, $user);
        } else {
            $rows = $this->collectRowsWithLimit($laporan, $filter, $user, $maxBaris, 'xlsx');
            $jumlahBaris = count($rows);
            $total = $laporan->total($filter, $user);
        }
        $kop = $this->helper->buildKop($laporan, $filter, $user->name);
        $kolom = $laporan->kolom($filter);
        $filename = $this->buildFilename($laporan->kode(), $filter, 'xlsx');

        $export = new LaporanXlsxExport($laporan, $kolom, $rows, $total, $kop, $this->helper);

        return [
            'response' => Excel::download($export, $filename),
            'filename' => $filename,
            'jumlah_baris' => $jumlahBaris,
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<array<string, mixed>>
     */
    private function collectRowsWithLimit(
        Laporan $laporan,
        array $filter,
        User $user,
        int $maxBaris,
        string $format,
    ): array {
        $rows = [];
        $count = 0;

        foreach ($laporan->baris($filter, $user) as $row) {
            $count++;
            if ($count > $maxBaris) {
                throw LaporanException::laporanTerlaluBesar($count, $maxBaris, $format);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function buildFilename(string $kode, array $filter, string $ext): string
    {
        $periode = $this->helper->resolvePeriode($filter);

        return sprintf('laporan-%s-%s_%s.%s', $kode, $periode['dari'], $periode['sampai'], $ext);
    }
}
