<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UstadzResource extends JsonResource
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
            'user_id' => $this->user_id,
            'nama' => $this->nama,
            'no_hp' => $this->no_hp,
            'jabatan' => $this->jabatan,
            'kelas' => $this->whenLoaded('kelas', fn () => $this->kelas->map(
                fn ($kelas): array => ['id' => $kelas->id, 'nama' => $kelas->nama],
            )),
            'asrama' => $this->whenLoaded('asramas', fn () => $this->asramas->map(
                fn ($asrama): array => ['id' => $asrama->id, 'nama' => $asrama->nama],
            )),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
