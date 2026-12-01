<?php

namespace App\Http\Resources;

use App\Models\Tagihan;
use App\Services\TagihanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TunggakanResource extends JsonResource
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
            'santri' => [
                'id' => $tagihan->santri->id,
                'nis' => $tagihan->santri->nis,
                'nama' => $tagihan->santri->nama,
                'kelas' => $tagihan->santri->kelas?->nama,
            ],
            'jenis_tagihan' => $tagihan->jenisTagihan->nama,
            'periode' => $tagihan->periode,
            'nominal' => $tagihan->nominal,
            'total_terbayar' => $terbayar,
            'sisa' => TagihanService::sisaTagihan((int) $tagihan->nominal, $terbayar),
            'jatuh_tempo' => $tagihan->jatuh_tempo->toDateString(),
            'status' => $tagihan->status->value,
        ];
    }
}
