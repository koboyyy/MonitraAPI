<?php

namespace App\Services;

use App\Enums\JenisPerizinan;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPerizinan;
use App\Events\KehadiranSubuhDiubah;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\Perizinan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MaterialisasiKehadiranIzin
{
    /**
     * @return array{dibuat: int, dilewati: int}
     */
    public function terapkan(Perizinan $permit, ?Carbon $tanggalBatas = null): array
    {
        if (! in_array($permit->status, [StatusPerizinan::Disetujui, StatusPerizinan::Diajukan], true)) {
            if ($permit->status !== StatusPerizinan::Disetujui) {
                return ['dibuat' => 0, 'dilewati' => 0];
            }
        }

        $start = $permit->mulai_pada?->copy()->startOfDay()
            ?? Carbon::parse($permit->tgl_mulai)->startOfDay();
        $plannedEnd = $permit->selesai_pada?->copy()
            ?? Carbon::parse($permit->tgl_rencana_kembali)->endOfDay();
        $today = ($tanggalBatas ?? now()->copy())->timezone('Asia/Jakarta')->startOfDay();
        $end = $plannedEnd->copy()->startOfDay()->lessThan($today)
            ? $plannedEnd->copy()->startOfDay()
            : $today;

        $dibuat = 0;
        $dilewati = 0;
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            if ($permit->santri?->tgl_masuk !== null
                && $cursor->lt(Carbon::parse($permit->santri->tgl_masuk)->startOfDay())) {
                $cursor->addDay();

                continue;
            }

            $kinds = JenisKegiatan::query()
                ->where('is_active', true)
                ->get(['id', 'hari', 'jam_mulai', 'jam_selesai', 'kode_sistem']);

            foreach ($kinds as $kind) {
                $days = is_array($kind->hari) ? $kind->hari : [];
                if (! in_array($cursor->dayOfWeek, $days, true)) {
                    continue;
                }

                $sessionStart = Carbon::parse($cursor->toDateString().' '.$kind->jam_mulai, 'Asia/Jakarta');
                $sessionEnd = Carbon::parse($cursor->toDateString().' '.$kind->jam_selesai, 'Asia/Jakarta');
                $permitStart = $permit->mulai_pada?->copy() ?? $start->copy();
                $permitEnd = $permit->selesai_pada?->copy() ?? $plannedEnd->copy();

                if (! ($sessionStart->lt($permitEnd) && $permitStart->lt($sessionEnd))) {
                    continue;
                }

                $existing = Kehadiran::query()
                    ->where('santri_id', $permit->santri_id)
                    ->where('jenis_kegiatan_id', $kind->id)
                    ->whereDate('tanggal', $cursor->toDateString())
                    ->first();

                if ($existing !== null) {
                    $dilewati++;

                    continue;
                }

                $attendance = Kehadiran::query()->create([
                    'santri_id' => $permit->santri_id,
                    'jenis_kegiatan_id' => $kind->id,
                    'tanggal' => $cursor->toDateString(),
                    'status' => $permit->jenis === JenisPerizinan::Sakit
                        ? StatusKehadiran::Sakit
                        : StatusKehadiran::Izin,
                    'menit_terlambat' => 0,
                    'catatan' => null,
                    'dicatat_oleh' => $permit->diputuskan_oleh ?? $permit->diajukan_oleh,
                    'perizinan_id' => $permit->id,
                ]);
                if ($kind->kode_sistem === 'subuh_berjamaah') {
                    DB::afterCommit(fn () => event(new KehadiranSubuhDiubah((int) $attendance->santri_id)));
                }
                $dibuat++;
            }

            $cursor->addDay();
        }

        return ['dibuat' => $dibuat, 'dilewati' => $dilewati];
    }

    public function hapusUntukPerizinan(Perizinan $permit): int
    {
        return Kehadiran::query()->where('perizinan_id', $permit->id)->delete();
    }
}
