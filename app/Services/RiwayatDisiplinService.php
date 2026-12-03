<?php

namespace App\Services;

use App\Models\Pelanggaran;
use App\Models\Pembinaan;

class RiwayatDisiplinService
{
    /**
     * @return list<array{jenis_entri: string, tanggal: string, id: int, data: Pelanggaran|Pembinaan}>
     */
    public function list(int $santriId): array
    {
        $pelanggaran = Pelanggaran::query()
            ->where('santri_id', $santriId)
            ->with(['jenisPelanggaran:id,nama,kategori,poin', 'pencatat:id,name'])
            ->get();

        $pembinaan = Pembinaan::query()
            ->where('santri_id', $santriId)
            ->with([
                'pelanggaran:id,tanggal,jenis_pelanggaran_id,poin',
                'pelanggaran.jenisPelanggaran:id,nama,kategori',
                'petugas:id,name',
            ])
            ->get();

        $entries = [];

        foreach ($pelanggaran as $record) {
            $entries[] = [
                'jenis_entri' => 'pelanggaran',
                'tanggal' => $record->tanggal->toDateString(),
                'id' => (int) $record->id,
                'data' => $record,
            ];
        }

        foreach ($pembinaan as $record) {
            $entries[] = [
                'jenis_entri' => 'pembinaan',
                'tanggal' => $record->tanggal->toDateString(),
                'id' => (int) $record->id,
                'data' => $record,
            ];
        }

        usort($entries, function (array $a, array $b): int {
            $tanggalCompare = strcmp($b['tanggal'], $a['tanggal']);

            if ($tanggalCompare !== 0) {
                return $tanggalCompare;
            }

            return $b['id'] <=> $a['id'];
        });

        return $entries;
    }
}
