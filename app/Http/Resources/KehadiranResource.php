<?php

namespace App\Http\Resources;

use App\Models\Kehadiran;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KehadiranResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Kehadiran $attendance */
        $attendance = $this->resource;

        return [
            'id' => $attendance->id,
            'santri_id' => $attendance->santri_id,
            'jenis_kegiatan_id' => $attendance->jenis_kegiatan_id,
            'tanggal' => $attendance->tanggal?->toDateString(),
            'status' => $attendance->status->value,
            'menit_terlambat' => $attendance->menit_terlambat,
            'catatan' => $attendance->catatan,
            'dicatat_oleh' => $attendance->dicatat_oleh,
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $attendance->santri->id,
                'nis' => $attendance->santri->nis,
                'nama' => $attendance->santri->nama,
            ]),
            'jenis_kegiatan' => $this->whenLoaded('jenisKegiatan', fn (): array => [
                'id' => $attendance->jenisKegiatan->id,
                'nama' => $attendance->jenisKegiatan->nama,
                'wajib' => $attendance->jenisKegiatan->wajib,
            ]),
            'pencatat' => $this->whenLoaded('pencatat', fn (): array => [
                'id' => $attendance->pencatat->id,
                'name' => $attendance->pencatat->name,
            ]),
            'created_at' => $attendance->created_at?->toIso8601String(),
            'updated_at' => $attendance->updated_at?->toIso8601String(),
        ];
    }
}
