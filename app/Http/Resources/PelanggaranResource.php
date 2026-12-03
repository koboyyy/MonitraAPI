<?php

namespace App\Http\Resources;

use App\Models\Pelanggaran;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PelanggaranResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Pelanggaran $pelanggaran */
        $pelanggaran = $this->resource;

        return [
            'id' => $pelanggaran->id,
            'santri_id' => $pelanggaran->santri_id,
            'jenis_pelanggaran_id' => $pelanggaran->jenis_pelanggaran_id,
            'tanggal' => $pelanggaran->tanggal?->toDateString(),
            'deskripsi' => $pelanggaran->deskripsi,
            'poin' => $pelanggaran->poin,
            'dicatat_oleh' => $pelanggaran->dicatat_oleh,
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $pelanggaran->santri->id,
                'nis' => $pelanggaran->santri->nis,
                'nama' => $pelanggaran->santri->nama,
                'kelas' => $pelanggaran->santri->relationLoaded('kelas') && $pelanggaran->santri->kelas !== null
                    ? [
                        'id' => $pelanggaran->santri->kelas->id,
                        'nama' => $pelanggaran->santri->kelas->nama,
                    ]
                    : null,
            ]),
            'jenis_pelanggaran' => $this->whenLoaded('jenisPelanggaran', fn (): array => [
                'id' => $pelanggaran->jenisPelanggaran->id,
                'nama' => $pelanggaran->jenisPelanggaran->nama,
                'kategori' => $pelanggaran->jenisPelanggaran->kategori->value,
                'poin' => $pelanggaran->jenisPelanggaran->poin,
            ]),
            'pencatat' => $this->whenLoaded('pencatat', fn (): ?array => $pelanggaran->pencatat === null ? null : [
                'id' => $pelanggaran->pencatat->id,
                'name' => $pelanggaran->pencatat->name,
            ]),
            'created_at' => $pelanggaran->created_at?->toIso8601String(),
            'updated_at' => $pelanggaran->updated_at?->toIso8601String(),
        ];
    }
}
