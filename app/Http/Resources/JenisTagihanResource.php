<?php

namespace App\Http\Resources;

use App\Models\JenisTagihan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JenisTagihanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var JenisTagihan $jenisTagihan */
        $jenisTagihan = $this->resource;

        return [
            'id' => $jenisTagihan->id,
            'nama' => $jenisTagihan->nama,
            'nominal_default' => $jenisTagihan->nominal_default,
            'periodik' => $jenisTagihan->periodik,
            'is_active' => $jenisTagihan->is_active,
            'created_at' => $jenisTagihan->created_at?->toIso8601String(),
            'updated_at' => $jenisTagihan->updated_at?->toIso8601String(),
        ];
    }
}
