<?php

namespace App\Http\Resources;

use App\Models\Tagihan;
use App\Services\TagihanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagihanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Tagihan $tagihan */
        $tagihan = $this->resource;
        $terbayar = (int) ($tagihan->pembayaran_non_void_sum ?? 0);

        return [
            'id' => $tagihan->id,
            'santri_id' => $tagihan->santri_id,
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $tagihan->santri->id,
                'nis' => $tagihan->santri->nis,
                'nama' => $tagihan->santri->nama,
                'kelas' => $tagihan->santri->kelas?->nama,
            ]),
            'jenis_tagihan_id' => $tagihan->jenis_tagihan_id,
            'jenis_tagihan' => $this->whenLoaded('jenisTagihan', fn (): array => [
                'id' => $tagihan->jenisTagihan->id,
                'nama' => $tagihan->jenisTagihan->nama,
                'periodik' => $tagihan->jenisTagihan->periodik,
            ]),
            'periode' => $tagihan->periode,
            'nominal' => $tagihan->nominal,
            'total_terbayar' => $terbayar,
            'sisa' => TagihanService::sisaTagihan((int) $tagihan->nominal, $terbayar),
            'jatuh_tempo' => $tagihan->jatuh_tempo?->toDateString(),
            'status' => $tagihan->status?->value,
            'keterangan' => $tagihan->keterangan,
            'pembayaran' => PembayaranResource::collection($this->whenLoaded('pembayarans')),
            'created_at' => $tagihan->created_at?->toIso8601String(),
            'updated_at' => $tagihan->updated_at?->toIso8601String(),
        ];
    }
}
