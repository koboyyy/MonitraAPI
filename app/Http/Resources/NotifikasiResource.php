<?php

namespace App\Http\Resources;

use App\Models\Notifikasi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotifikasiResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Notifikasi $notifikasi */
        $notifikasi = $this->resource;

        return [
            'id' => $notifikasi->id,
            'tipe' => $notifikasi->tipe->value,
            'judul' => $notifikasi->judul,
            'isi' => $notifikasi->isi,
            'ref_type' => $notifikasi->ref_type,
            'ref_id' => $notifikasi->ref_id,
            'is_read' => $notifikasi->is_read,
            'read_at' => $notifikasi->read_at?->toIso8601String(),
            'push_status' => $notifikasi->push_status->value,
            'created_at' => $notifikasi->created_at?->toIso8601String(),
        ];
    }
}
