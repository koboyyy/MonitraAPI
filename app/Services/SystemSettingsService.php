<?php

namespace App\Services;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\DB;

class SystemSettingsService
{
    private const array DEFAULT_SETTINGS = [
        'bobot_skor' => [
            'ibadah' => 30,
            'kehadiran_harian' => 25,
            'tahfidz' => 20,
            'disiplin' => 25,
        ],
        'peringatan_dini' => [
            'alpa_berturut_turut' => 3,
            'poin_pelanggaran' => 35,
            'penurunan_skor_dua_minggu' => 15,
            'keterlambatan_tagihan' => 7,
        ],
        'keuangan' => [
            'termin_cicilan_maksimal' => 3,
            'pembulatan_infak' => 5000,
        ],
    ];

    public function __construct(private RaporSettingService $raporSettingService) {}

    public function get(): array
    {
        $savedSettings = Pengaturan::query()
            ->where('kunci', 'sistem')
            ->value('nilai');
        $savedSettings = is_array($savedSettings) ? $savedSettings : [];

        return [
            'bobot_skor' => array_replace(
                self::DEFAULT_SETTINGS['bobot_skor'],
                is_array($savedSettings['bobot_skor'] ?? null) ? $savedSettings['bobot_skor'] : [],
            ),
            'peringatan_dini' => array_replace(
                self::DEFAULT_SETTINGS['peringatan_dini'],
                is_array($savedSettings['peringatan_dini'] ?? null) ? $savedSettings['peringatan_dini'] : [],
            ),
            'jadwal_rapor' => $this->raporSettingService->get(),
            'keuangan' => array_replace(
                self::DEFAULT_SETTINGS['keuangan'],
                is_array($savedSettings['keuangan'] ?? null) ? $savedSettings['keuangan'] : [],
            ),
        ];
    }

    public function update(array $settings, int $actorId): array
    {
        $systemSettings = [
            'bobot_skor' => array_map('intval', $settings['bobot_skor']),
            'peringatan_dini' => array_map('intval', $settings['peringatan_dini']),
            'keuangan' => array_map('intval', $settings['keuangan']),
        ];
        $reportSettings = [
            'hari' => (int) $settings['jadwal_rapor']['hari'],
            'jam' => $settings['jadwal_rapor']['jam'],
            'pesan_pembuka' => $settings['jadwal_rapor']['pesan_pembuka'],
            'siapkan_jam_sebelum' => (int) $settings['jadwal_rapor']['siapkan_jam_sebelum'],
        ];

        DB::transaction(function () use ($systemSettings, $reportSettings, $actorId): void {
            Pengaturan::query()->updateOrCreate(
                ['kunci' => 'sistem'],
                ['nilai' => $systemSettings, 'diubah_oleh' => $actorId],
            );
            $this->raporSettingService->update($reportSettings, $actorId);
        });

        return $this->get();
    }
}
