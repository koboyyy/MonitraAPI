<?php

namespace App\Http\Resources;

use App\Models\Aktivitas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AktivitasResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Aktivitas $activity */
        $activity = $this->resource;

        return [
            'id' => $activity->id,
            'santri_id' => $activity->santri_id,
            'jenis_kegiatan_id' => $activity->jenis_kegiatan_id,
            'tanggal' => $activity->tanggal?->toDateString(),
            'ringkasan' => $activity->ringkasan,
            'detail' => $activity->detail,
            'dicatat_oleh' => $activity->dicatat_oleh,
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $activity->santri->id,
                'nis' => $activity->santri->nis,
                'nama' => $activity->santri->nama,
            ]),
            'jenis_kegiatan' => $this->whenLoaded('jenisKegiatan', fn (): array => [
                'id' => $activity->jenisKegiatan->id,
                'nama' => $activity->jenisKegiatan->nama,
                'kategori' => $activity->jenisKegiatan->kategori->value,
                'is_active' => $activity->jenisKegiatan->is_active,
            ]),
            'pencatat' => $this->whenLoaded('pencatat', fn (): array => [
                'id' => $activity->pencatat->id,
                'name' => $activity->pencatat->name,
            ]),
            'created_at' => $activity->created_at?->toIso8601String(),
            'updated_at' => $activity->updated_at?->toIso8601String(),
        ];
    }
}
