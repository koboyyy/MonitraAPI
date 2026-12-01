<?php

namespace App\Http\Resources;

use App\Models\UangSakuTransaksi;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UangSakuTransaksiResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UangSakuTransaksi $transaksi */
        $transaksi = $this->resource;

        return [
            'id' => $transaksi->id,
            'santri_id' => $transaksi->santri_id,
            'tipe' => $transaksi->tipe->value,
            'jumlah' => $transaksi->jumlah,
            'saldo_setelah' => $transaksi->saldo_setelah,
            'tanggal' => $transaksi->tanggal?->toDateString(),
            'keterangan' => $transaksi->keterangan,
            'is_void' => $transaksi->is_void,
            'void_reason' => $transaksi->void_reason,
            'void_at' => $transaksi->void_at?->toIso8601String(),
            'pencatat' => $this->whenLoaded('pencatat', fn (): ?array => $transaksi->pencatat === null ? null : [
                'id' => $transaksi->pencatat->id,
                'nama' => $transaksi->pencatat->name,
            ]),
            'petugas_void' => $this->whenLoaded('petugasVoid', fn (): ?array => $transaksi->petugasVoid === null ? null : [
                'id' => $transaksi->petugasVoid->id,
                'nama' => $transaksi->petugasVoid->name,
            ]),
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $transaksi->santri->id,
                'nis' => $transaksi->santri->nis,
                'nama' => $transaksi->santri->nama,
            ]),
            'created_at' => $transaksi->created_at?->toIso8601String(),
        ];
    }
}
