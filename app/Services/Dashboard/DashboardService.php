<?php

namespace App\Services\Dashboard;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function __construct(
        private PimpinanAdminDashboard $pimpinanAdminDashboard,
        private KepalaPengasuhanDashboard $kepalaPengasuhanDashboard,
        private BendaharaDashboard $bendaharaDashboard,
        private UstadzDashboard $ustadzDashboard,
    ) {}

    /**
     * @return array{
     *     role: string,
     *     periode: array{hari_ini: string, bulan_ini_dari: string, bulan_ini_sampai: string},
     *     kartu: array<string, mixed>,
     *     grafik: array<string, mixed>,
     *     diperbarui_pada: string,
     * }
     */
    public function build(User $user): array
    {
        $role = $user->role instanceof Role ? $user->role : Role::tryFrom((string) $user->role);

        if ($role === null) {
            throw new AuthorizationException(__('api.errors.forbidden'));
        }

        $now = Carbon::now('Asia/Jakarta');
        $hariIni = $now->copy()->startOfDay();
        $bulanDari = $now->copy()->startOfMonth();
        $bulanSampai = $now->copy()->endOfMonth();

        $payload = match ($role) {
            Role::Admin, Role::Pimpinan => $this->pimpinanAdminDashboard->build(
                $user,
                $hariIni,
                $bulanDari,
                $bulanSampai,
            ),
            Role::KepalaPengasuhan => $this->kepalaPengasuhanDashboard->build(
                $user,
                $hariIni,
                $bulanDari,
                $bulanSampai,
            ),
            Role::Bendahara => $this->bendaharaDashboard->build(
                $hariIni,
                $bulanDari,
                $bulanSampai,
            ),
            Role::Ustadz => $this->ustadzDashboard->build(
                $user,
                $hariIni,
                $bulanDari,
                $bulanSampai,
            ),
            default => throw new AuthorizationException(__('api.errors.forbidden')),
        };

        return [
            'role' => $role->value,
            'periode' => [
                'hari_ini' => $hariIni->toDateString(),
                'bulan_ini_dari' => $bulanDari->toDateString(),
                'bulan_ini_sampai' => $bulanSampai->toDateString(),
            ],
            'kartu' => $payload['kartu'],
            'grafik' => $payload['grafik'],
            'diperbarui_pada' => $now->toIso8601String(),
        ];
    }
}
