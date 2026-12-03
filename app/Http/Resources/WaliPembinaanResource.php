<?php

namespace App\Http\Resources;

use App\Models\Pembinaan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WaliPembinaanResource extends JsonResource
{
    /**
     * Excludes internal counseling notes (`catatan`) and staff identity (`petugas_id`/`petugas`).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Pembinaan $pembinaan */
        $pembinaan = $this->resource;

        return [
            'id' => $pembinaan->id,
            'santri_id' => $pembinaan->santri_id,
            'pelanggaran_id' => $pembinaan->pelanggaran_id,
            'jenis' => $pembinaan->jenis->value,
            'tanggal' => $pembinaan->tanggal?->toDateString(),
            'status' => $pembinaan->status->value,
            'pelanggaran' => $this->whenLoaded('pelanggaran', fn (): ?array => $pembinaan->pelanggaran === null ? null : [
                'id' => $pembinaan->pelanggaran->id,
                'tanggal' => $pembinaan->pelanggaran->tanggal?->toDateString(),
                'poin' => $pembinaan->pelanggaran->poin,
                'jenis_pelanggaran' => $pembinaan->pelanggaran->relationLoaded('jenisPelanggaran')
                    && $pembinaan->pelanggaran->jenisPelanggaran !== null
                    ? [
                        'id' => $pembinaan->pelanggaran->jenisPelanggaran->id,
                        'nama' => $pembinaan->pelanggaran->jenisPelanggaran->nama,
                        'kategori' => $pembinaan->pelanggaran->jenisPelanggaran->kategori->value,
                    ]
                    : null,
            ]),
            'created_at' => $pembinaan->created_at?->toIso8601String(),
            'updated_at' => $pembinaan->updated_at?->toIso8601String(),
        ];
    }
}
