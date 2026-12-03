<?php

namespace App\Exceptions;

use RuntimeException;

class LaporanException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public static function laporanTerlaluBesar(int $jumlahBaris, int $maxBaris, string $format): self
    {
        $formatLabel = strtoupper($format);

        return new self(
            'LAPORAN_TERLALU_BESAR',
            "Jumlah baris laporan melebihi batas ekspor {$formatLabel} (maksimal {$maxBaris} baris). Silakan persempit filter periode, kelas, atau santri.",
            422,
        );
    }

    public static function formatTidakDidukung(string $kode, string $format): self
    {
        $formatLabel = strtoupper($format);

        return new self(
            'FORMAT_TIDAK_DIDUKUNG',
            "Format ekspor {$formatLabel} tidak didukung untuk laporan {$kode}. Gunakan format PDF.",
            422,
        );
    }
}
