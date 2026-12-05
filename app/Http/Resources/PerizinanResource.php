<?php

namespace App\Http\Resources;

use App\Models\Perizinan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerizinanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Perizinan $permit */
        $permit = $this->resource;

        return [
            'id' => $permit->id,
            'santri_id' => $permit->santri_id,
            'jenis' => $permit->jenis->value,
            'alasan' => $permit->alasan,
            'mulai_pada' => $permit->mulai_pada?->toIso8601String()
                ?? $permit->tgl_mulai?->toDateString().' 00:00:00',
            'selesai_pada' => $permit->selesai_pada?->toIso8601String()
                ?? $permit->tgl_rencana_kembali?->toDateString().' 23:59:59',
            'tgl_mulai' => $permit->tgl_mulai?->toDateString(),
            'tgl_rencana_kembali' => $permit->tgl_rencana_kembali?->toDateString(),
            'tgl_berangkat_aktual' => $permit->tgl_berangkat_aktual?->toIso8601String(),
            'tgl_kembali_aktual' => $permit->tgl_kembali_aktual?->toIso8601String(),
            'status' => $permit->status->value,
            'realisasi' => $permit->realisasi?->value,
            'terlambat_menit' => $this->when(
                array_key_exists('terlambat_menit', $permit->getAttributes()),
                fn (): int => (int) $permit->terlambat_menit,
            ),
            'diajukan_oleh' => $permit->diajukan_oleh,
            'disetujui_oleh' => $permit->disetujui_oleh,
            'catatan_keputusan' => $permit->catatan_keputusan,
            'diputuskan_pada' => $permit->diputuskan_pada?->toIso8601String(),
            'dibatalkan_pada' => $permit->dibatalkan_pada?->toIso8601String(),
            'alasan_pembatalan' => $permit->alasan_pembatalan,
            'ubah_hapus_diizinkan' => in_array($permit->status->value, ['menunggu', 'diajukan'], true),
            'linimasa' => [
                ['tahap' => 'diajukan', 'pada' => $permit->created_at?->toIso8601String()],
                [
                    'tahap' => 'diproses',
                    'pada' => $permit->diputuskan_pada?->toIso8601String(),
                ],
                [
                    'tahap' => $permit->status->value,
                    'pada' => $permit->diputuskan_pada?->toIso8601String()
                        ?? $permit->dibatalkan_pada?->toIso8601String()
                        ?? $permit->updated_at?->toIso8601String(),
                    'catatan' => $permit->catatan_keputusan,
                ],
            ],
            'terlambat_hari' => $this->when(
                array_key_exists('terlambat_hari', $permit->getAttributes()),
                fn (): int => (int) $permit->terlambat_hari,
            ),
            'santri' => $this->whenLoaded('santri', fn (): array => [
                'id' => $permit->santri->id,
                'nis' => $permit->santri->nis,
                'nama' => $permit->santri->nama,
                'kelas' => $permit->santri->kelas === null ? null : [
                    'id' => $permit->santri->kelas->id,
                    'nama' => $permit->santri->kelas->nama,
                ],
            ]),
            'pengaju' => ($request->user()?->role?->value ?? $request->user()?->role) === 'wali'
                ? null
                : $this->whenLoaded('diajukanOleh', fn (): array => [
                    'id' => $permit->diajukanOleh->id,
                    'name' => $permit->diajukanOleh->name,
                ]),
            'penyetuju' => ($request->user()?->role?->value ?? $request->user()?->role) === 'wali'
                ? null
                : $this->whenLoaded('diputuskanOleh', fn (): ?array => $permit->diputuskanOleh === null ? null : [
                    'id' => $permit->diputuskanOleh->id,
                    'name' => $permit->diputuskanOleh->name,
                    'role' => $permit->diputuskanOleh->role->value,
                ]),
            'created_at' => $permit->created_at?->toIso8601String(),
            'updated_at' => $permit->updated_at?->toIso8601String(),
        ];
    }
}
