<?php

namespace App\Http\Resources;

use App\Models\PembayaranQris;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PembayaranQrisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var PembayaranQris $qris */
        $qris = $this->resource;

        return [
            'id' => $qris->id,
            'reference' => $qris->reference,
            'tagihan_id' => $qris->tagihan_id,
            'santri_id' => $qris->santri_id,
            'jumlah' => $qris->jumlah,
            'status' => $qris->status->value,
            'mode' => 'demo',
            'qr_payload' => $qris->qr_payload,
            'expires_at' => $qris->expires_at->toIso8601String(),
            'paid_at' => $qris->paid_at?->toIso8601String(),
            'pembayaran_id' => $qris->pembayaran_id,
            'created_at' => $qris->created_at?->toIso8601String(),
        ];
    }
}
