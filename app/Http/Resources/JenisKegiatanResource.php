<?php

namespace App\Http\Resources;

use App\Models\JenisKegiatan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JenisKegiatanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var JenisKegiatan $kind */
        $kind = $this->resource;

        return [
            'id' => $kind->id,
            'nama' => $kind->nama,
            'kategori' => $kind->kategori->value,
            'hari' => $kind->hari,
            'jam_mulai' => substr((string) $kind->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $kind->jam_selesai, 0, 5),
            'wajib' => $kind->wajib,
            'is_active' => $kind->is_active,
            'kode_sistem' => $kind->kode_sistem,
            'created_at' => $kind->created_at?->toIso8601String(),
            'updated_at' => $kind->updated_at?->toIso8601String(),
        ];
    }
}
