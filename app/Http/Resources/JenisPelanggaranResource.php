<?php

namespace App\Http\Resources;

use App\Models\JenisPelanggaran;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JenisPelanggaranResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var JenisPelanggaran $jenis */
        $jenis = $this->resource;

        return [
            'id' => $jenis->id,
            'nama' => $jenis->nama,
            'kategori' => $jenis->kategori->value,
            'poin' => $jenis->poin,
            'is_active' => $jenis->is_active,
            'created_at' => $jenis->created_at?->toIso8601String(),
            'updated_at' => $jenis->updated_at?->toIso8601String(),
        ];
    }
}
