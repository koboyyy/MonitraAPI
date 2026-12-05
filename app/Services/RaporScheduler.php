<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class RaporScheduler
{
    public function __construct(private RaporSettingService $settingService) {}

    public function jadwalBerikutnya(?Carbon $sekarang = null): Carbon
    {
        $now = ($sekarang ?? Carbon::now('Asia/Jakarta'))->copy()->setTimezone('Asia/Jakarta');
        $setting = $this->settingService->get();
        [$hour, $minute] = array_map('intval', explode(':', $setting['jam']));
        $candidate = $now->copy()->startOfSecond();
        $hariCarbon = (int) $setting['hari'] === 7 ? 0 : (int) $setting['hari'];

        while ((int) $candidate->dayOfWeek !== $hariCarbon) {
            $candidate->addDay();
        }

        $candidate->setTime($hour, $minute, 0);
        if ($candidate->lte($now)) {
            $candidate->addWeek();
        }

        return $candidate;
    }

    public function jadwalDariTanggal(Carbon $sekarang): array
    {
        $schedule = $this->jadwalBerikutnya($sekarang);

        return [
            'jadwal_terbit' => $schedule,
            'periode_mulai' => $schedule->copy()->subDays(6)->startOfDay(),
            'periode_selesai' => $schedule->copy()->startOfDay(),
        ];
    }

    public function periodeUntukJadwal(Carbon $jadwal): array
    {
        return [
            'periode_mulai' => $jadwal->copy()->subDays(6)->startOfDay(),
            'periode_selesai' => $jadwal->copy()->startOfDay(),
        ];
    }

    public function dalamCatchUp(Carbon $jadwal, Carbon $now): bool
    {
        return $jadwal->lte($now) && $jadwal->gte($now->copy()->subHours(48));
    }

    public function bolehSiapkan(Carbon $jadwal, Carbon $now): bool
    {
        $hours = $this->settingService->get()['siapkan_jam_sebelum'];

        return $now->gte($jadwal->copy()->subHours($hours)) && $jadwal->gte($now->copy()->subHours(48));
    }
}
