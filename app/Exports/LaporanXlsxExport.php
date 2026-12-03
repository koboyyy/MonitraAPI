<?php

namespace App\Exports;

use App\Services\Laporan\Laporan;
use App\Services\Laporan\LaporanMetadataHelper;
use Generator;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LaporanXlsxExport extends DefaultValueBinder implements FromGenerator, WithColumnFormatting, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithFreezePane, WithHeadings, WithStrictNullComparison, WithTitle
{
    private const HEADER_ROW = 8;

    /**
     * @param  list<array{key: string, label: string, tipe: string}>  $kolom
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $total
     * @param  array<string, mixed>  $kop
     */
    public function __construct(
        private Laporan $laporan,
        private array $kolom,
        private array $rows,
        private array $total,
        private array $kop,
        private LaporanMetadataHelper $helper,
    ) {}

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function freezePane(): string
    {
        return 'A'.(self::HEADER_ROW + 1);
    }

    public function title(): string
    {
        return substr($this->laporan->kode(), 0, 31);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(
            fn (array $col): string => $col['label'],
            $this->kolom,
        );
    }

    public function generator(): Generator
    {
        foreach ($this->rows as $row) {
            $line = [];
            foreach ($this->kolom as $col) {
                $line[] = $this->convertValueForExcel($row[$col['key']] ?? null, $col['tipe']);
            }
            yield $line;
        }
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->kolom as $index => $col) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);

            $format = match ($col['tipe']) {
                'uang' => '#,##0',
                'tanggal' => 'dd/mm/yyyy',
                'persen' => '0.0',
                'angka' => '#,##0.##',
                default => '@',
            };

            $formats[$letter] = $format;
        }

        return $formats;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $colCount = max(1, count($this->kolom));
                $lastCol = Coordinate::stringFromColumnIndex($colCount);

                // Write Kop header in rows 1..6
                $sheet->setCellValue('A1', $this->kop['nama_pondok']);
                $sheet->setCellValue('A2', $this->kop['alamat']);
                $sheet->setCellValue('A3', $this->kop['judul']);
                $sheet->setCellValue('A4', 'Periode: '.$this->kop['periode_teks']);
                $sheet->setCellValue('A5', 'Filter: '.$this->kop['filter_teks']);
                $sheet->setCellValue('A6', 'Dicetak: '.$this->kop['tanggal_cetak'].' | Dicetak oleh: '.$this->kop['dicetak_oleh']);

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(11);
                $sheet->getStyle('A4:A6')->getFont()->setSize(10);

                // Style column header row
                $headerRange = 'A'.self::HEADER_ROW.":{$lastCol}".self::HEADER_ROW;
                $sheet->getStyle($headerRange)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E5E7EB'],
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ],
                ]);

                // Write total row right after data rows
                $totalRowIndex = self::HEADER_ROW + 1 + count($this->rows);
                $mappedTotal = $this->helper->mapTotalRow($this->kolom, $this->total);

                foreach ($this->kolom as $index => $col) {
                    $letter = Coordinate::stringFromColumnIndex($index + 1);
                    $val = $mappedTotal[$col['key']] ?? null;
                    if ($index === 0) {
                        $sheet->setCellValueExplicit("{$letter}{$totalRowIndex}", 'TOTAL', DataType::TYPE_STRING);
                    } else {
                        $converted = $this->convertValueForExcel($val, $col['tipe']);
                        if ($converted !== null) {
                            $sheet->setCellValue("{$letter}{$totalRowIndex}", $converted);
                        }
                    }
                }

                $totalRange = "A{$totalRowIndex}:{$lastCol}{$totalRowIndex}";
                $sheet->getStyle($totalRange)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F3F4F6'],
                    ],
                    'borders' => [
                        'top' => ['borderStyle' => Border::BORDER_THIN],
                        'bottom' => ['borderStyle' => Border::BORDER_DOUBLE],
                    ],
                ]);

                // Write any extra summary lines (e.g. LP-05 per_metode/per_jenis_tagihan, LP-03 status counts, LP-06, LP-07)
                $summaryLines = $this->helper->buildSummaryLines($this->laporan, $this->total);
                $cursorRow = $totalRowIndex + 2;
                foreach ($summaryLines as $summaryLine) {
                    $sheet->setCellValueExplicit("A{$cursorRow}", $summaryLine['label'], DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("B{$cursorRow}", $summaryLine['nilai'], DataType::TYPE_STRING);
                    $cursorRow++;
                }

                // Set clean column widths without expensive full-scan AutoSize on thousands of rows
                foreach ($this->kolom as $index => $col) {
                    $letter = Coordinate::stringFromColumnIndex($index + 1);
                    $width = match ($col['tipe']) {
                        'tanggal' => 14,
                        'uang' => 18,
                        'persen' => 13,
                        'angka' => 14,
                        default => max(16, min(32, strlen($col['label']) + 8)),
                    };
                    $sheet->getColumnDimension($letter)->setWidth($width);
                }

                // Align numeric columns right
                if ($this->rows !== []) {
                    $lastDataRow = self::HEADER_ROW + count($this->rows);
                    foreach ($this->kolom as $index => $col) {
                        if (in_array($col['tipe'], ['uang', 'angka', 'persen'], true)) {
                            $letter = Coordinate::stringFromColumnIndex($index + 1);
                            $sheet->getStyle("{$letter}".(self::HEADER_ROW + 1).":{$letter}{$totalRowIndex}")
                                ->getAlignment()
                                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        }
                    }
                }
            },
        ];
    }

    private function convertValueForExcel(mixed $value, string $tipe): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($tipe) {
            'uang' => (int) $value,
            'persen' => (float) $value,
            'angka' => is_int($value) ? $value : (float) $value,
            'tanggal' => ExcelDate::PHPToExcel(Carbon::createFromFormat('Y-m-d', substr((string) $value, 0, 10), 'UTC')->startOfDay()),
            default => (string) $value,
        };
    }
}
