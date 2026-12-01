<?php

namespace App\Http\Resources;

use App\Models\Perizinan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerizinanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Perizinan $permit */
        $permit = $this->resource;

        return [
            'id' => $permit->id,
            'santri_id' => $permit->santri_id,
            'jenis' => $permit->jenis->value,
            'alasan' => $permit->alasan,
            'tgl_mulai' => $permit->tgl_mulai?->toDateString(),
            'tgl_rencana_kembali' => $permit->tgl_rencana_kembali?->toDateString(),
            'tgl_berangkat_aktual' => $permit->tgl_berangkat_aktual?->toIso8601String(),
            'tgl_kembali_aktual' => $permit->tgl_kembali_aktual?->toIso8601String(),
            'status' => $permit->status->value,
            'diajukan_oleh' => $permit->diajukan_oleh,
            'disetujui_oleh' => $permit->disetujui_oleh,
            'catatan_keputusan' => $permit->catatan_keputusan,
            'terlambat_hari' => $this->when(
                array_key_exists('terlambat_hari', $permit->getAttributes()),
                fn (): int => (int) $permit->terlambat_hari,
            ),
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $permit->santri->id,
                'nis' => $permit->santri->nis,
                'nama' => $permit->santri->nama,
                'kelas' => $permit->santri->kelas === null ? null : [
                    'id' => $permit->santri->kelas->id,
                    'nama' => $permit->santri->kelas->nama,
                ],
            ]),
            'pengaju' => $this->whenLoaded('diajukanOleh', fn (): array => [
                'id' => $permit->diajukanOleh->id,
                'name' => $permit->diajukanOleh->name,
            ]),
            'penyetuju' => $this->whenLoaded('disetujuiOleh', fn (): ?array => $permit->disetujuiOleh === null ? null : [
                'id' => $permit->disetujuiOleh->id,
                'name' => $permit->disetujuiOleh->name,
            ]),
            'created_at' => $permit->created_at?->toIso8601String(),
            'updated_at' => $permit->updated_at?->toIso8601String(),
        ];
    }
}
