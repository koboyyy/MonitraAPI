<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AsramaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'kapasitas' => $this->kapasitas,
            'musyrif_id' => $this->musyrif_id,
            'musyrif' => $this->whenLoaded('musyrif', fn (): ?array => $this->musyrif === null
                ? null
                : ['id' => $this->musyrif->id, 'nama' => $this->musyrif->nama]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
