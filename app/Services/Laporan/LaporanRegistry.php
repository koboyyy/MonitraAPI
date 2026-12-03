<?php

namespace App\Services\Laporan;

use App\Enums\Role;
use App\Models\User;
use App\Services\Laporan\Reports\Lp01Kehadiran;
use App\Services\Laporan\Reports\Lp02Aktivitas;
use App\Services\Laporan\Reports\Lp03Perizinan;
use App\Services\Laporan\Reports\Lp04Disiplin;
use App\Services\Laporan\Reports\Lp05Penerimaan;
use App\Services\Laporan\Reports\Lp06Tunggakan;
use App\Services\Laporan\Reports\Lp07UangSaku;
use App\Services\Laporan\Reports\Lp08RingkasanSantri;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class LaporanRegistry
{
    /**
     * @var array<string, class-string<Laporan>>
     */
    private const MAP = [
        'LP-01' => Lp01Kehadiran::class,
        'LP-02' => Lp02Aktivitas::class,
        'LP-03' => Lp03Perizinan::class,
        'LP-04' => Lp04Disiplin::class,
        'LP-05' => Lp05Penerimaan::class,
        'LP-06' => Lp06Tunggakan::class,
        'LP-07' => Lp07UangSaku::class,
        'LP-08' => Lp08RingkasanSantri::class,
    ];

    public function get(string $kode): Laporan
    {
        $normalized = strtoupper(trim($kode));
        $class = self::MAP[$normalized] ?? null;

        if ($class === null) {
            throw (new ModelNotFoundException)->setModel(Laporan::class, [$kode]);
        }

        return app($class);
    }

    public function getAuthorized(string $kode, User $user): Laporan
    {
        $laporan = $this->get($kode);

        if (! $this->isAllowed($laporan, $user)) {
            throw new AuthorizationException(__('api.errors.forbidden'));
        }

        return $laporan;
    }

    /**
     * @return list<Laporan>
     */
    public function semua(): array
    {
        return array_map(
            fn (string $class): Laporan => app($class),
            array_values(self::MAP),
        );
    }

    /**
     * @return list<array{kode: string, judul: string, parameter: list<string>}>
     */
    public function untukPeran(User $user): array
    {
        $result = [];

        foreach ($this->semua() as $laporan) {
            if (! $this->isAllowed($laporan, $user)) {
                continue;
            }

            $result[] = [
                'kode' => $laporan->kode(),
                'judul' => $laporan->judul(),
                'parameter' => $laporan->parameterDidukung(),
            ];
        }

        return $result;
    }

    public function isAllowed(Laporan $laporan, User $user): bool
    {
        $role = $user->role instanceof Role ? $user->role : Role::tryFrom((string) $user->role);

        return $role !== null && in_array($role, $laporan->peranDiizinkan(), true);
    }
}
