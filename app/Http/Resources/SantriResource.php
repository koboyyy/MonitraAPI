<?php

namespace App\Http\Resources;

use App\Models\Santri;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SantriResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Santri $santri */
        $santri = $this->resource;

        return [
            'id' => $santri->id,
            'nis' => $santri->nis,
            'nama' => $santri->nama,
            'jenis_kelamin' => $santri->jenis_kelamin?->value,
            'tempat_lahir' => $santri->tempat_lahir,
            'tgl_lahir' => $santri->tgl_lahir?->toDateString(),
            'alamat' => $santri->alamat,
            'kelas_id' => $santri->kelas_id,
            'kelas' => $this->whenLoaded('kelas', fn (): array => [
                'id' => $santri->kelas->id,
                'nama' => $santri->kelas->nama,
                'tingkat' => $santri->kelas->tingkat,
            ]),
            'asrama_id' => $santri->asrama_id,
            'asrama' => $this->whenLoaded('asrama', fn (): array => [
                'id' => $santri->asrama->id,
                'nama' => $santri->asrama->nama,
            ]),
            'wali_id' => $santri->wali_id,
            'wali' => $this->whenLoaded('wali', fn (): array => [
                'id' => $santri->wali->id,
                'nama' => $santri->wali->nama,
                'no_hp' => $santri->wali->no_hp,
            ]),
            'tgl_masuk' => $santri->tgl_masuk?->toDateString(),
            'status' => $santri->status?->value,
            'foto_path' => $santri->foto_path,
            'created_at' => $santri->created_at?->toIso8601String(),
            'updated_at' => $santri->updated_at?->toIso8601String(),
        ];
    }
}
