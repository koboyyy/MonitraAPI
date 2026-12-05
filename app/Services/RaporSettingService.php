<?php

namespace App\Services;

use App\Models\Pengaturan;

class RaporSettingService
{
    public function get(): array
    {
        $saved = Pengaturan::query()->where('kunci', 'rapor')->first();

        return [
            'hari' => (int) (($saved?->nilai['hari'] ?? config('pesantren.rapor.hari', 5))),
            'jam' => (string) (($saved?->nilai['jam'] ?? config('pesantren.rapor.jam', '16:00'))),
            'pesan_pembuka' => (string) (($saved?->nilai['pesan_pembuka'] ?? config('pesantren.rapor.pesan_pembuka', ''))),
            'siapkan_jam_sebelum' => (int) (($saved?->nilai['siapkan_jam_sebelum'] ?? config('pesantren.rapor.siapkan_jam_sebelum', 24))),
        ];
    }

    public function update(array $nilai, int $actorId): array
    {
        Pengaturan::query()->updateOrCreate(
            ['kunci' => 'rapor'],
            ['nilai' => $nilai, 'diubah_oleh' => $actorId],
        );

        return $this->get();
    }
}
