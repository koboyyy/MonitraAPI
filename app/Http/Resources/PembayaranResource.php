<?php

namespace App\Http\Resources;

use App\Models\Pembayaran;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PembayaranResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Pembayaran $pembayaran */
        $pembayaran = $this->resource;

        return [
            'id' => $pembayaran->id,
            'tagihan_id' => $pembayaran->tagihan_id,
            'no_kuitansi' => $pembayaran->no_kuitansi,
            'tgl_bayar' => $pembayaran->tgl_bayar?->toDateString(),
            'jumlah' => $pembayaran->jumlah,
            'metode' => $pembayaran->metode?->value,
            'is_void' => $pembayaran->is_void,
            'void_reason' => $pembayaran->void_reason,
            'void_by' => $pembayaran->void_by,
            'void_at' => $pembayaran->void_at?->toIso8601String(),
            'petugas_void' => $this->whenLoaded('petugasVoid', fn (): ?array => $pembayaran->petugasVoid === null ? null : [
                'id' => $pembayaran->petugasVoid->id,
                'nama' => $pembayaran->petugasVoid->name,
            ]),
            'pencatat' => $this->whenLoaded('pencatat', fn (): ?array => $pembayaran->pencatat === null ? null : [
                'id' => $pembayaran->pencatat->id,
                'nama' => $pembayaran->pencatat->name,
            ]),
            'tagihan' => $this->whenLoaded('tagihan', fn (): array => [
                'id' => $pembayaran->tagihan->id,
                'santri' => $pembayaran->tagihan->relationLoaded('santri') ? [
                    'id' => $pembayaran->tagihan->santri->id,
                    'nis' => $pembayaran->tagihan->santri->nis,
                    'nama' => $pembayaran->tagihan->santri->nama,
                ] : null,
                'jenis_tagihan' => $pembayaran->tagihan->jenisTagihan?->nama,
                'periode' => $pembayaran->tagihan->periode,
            ]),
            'created_at' => $pembayaran->created_at?->toIso8601String(),
        ];
    }
}
