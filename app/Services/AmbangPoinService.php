<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\AmbangPoin;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AmbangPoinService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        return AmbangPoin::query()
            ->orderBy('poin_min')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): AmbangPoin
    {
        return AmbangPoin::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): AmbangPoin
    {
        if ((int) $attributes['poin_min'] <= 0) {
            throw ValidationException::withMessages(['poin_min' => 'Poin minimum harus lebih dari nol.']);
        }

        if (AmbangPoin::query()->where('poin_min', (int) $attributes['poin_min'])->exists()) {
            throw new ConflictException('Poin minimum ambang sudah digunakan.');
        }

        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): AmbangPoin {
            $ambang = AmbangPoin::query()->create([
                'poin_min' => (int) $attributes['poin_min'],
                'tindakan_disarankan' => trim((string) $attributes['tindakan_disarankan']),
                'urutan' => AmbangPoin::query()->count() + 1,
            ]);

            $this->renumber();
            $ambang->refresh();

            $this->auditService->log(
                $actorId,
                'create',
                'ambang_poin',
                $ambang->id,
                null,
                $this->snapshot($ambang),
                $ip,
                $userAgent,
            );

            return $ambang;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        AmbangPoin $ambang,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): AmbangPoin {
        if (isset($attributes['poin_min']) && (int) $attributes['poin_min'] <= 0) {
            throw ValidationException::withMessages(['poin_min' => 'Poin minimum harus lebih dari nol.']);
        }

        if (isset($attributes['poin_min'])
            && AmbangPoin::query()->where('poin_min', (int) $attributes['poin_min'])->whereKeyNot($ambang->id)->exists()) {
            throw new ConflictException('Poin minimum ambang sudah digunakan.');
        }

        return DB::transaction(function () use ($ambang, $attributes, $actorId, $ip, $userAgent): AmbangPoin {
            $before = $this->snapshot($ambang);

            if (isset($attributes['tindakan_disarankan'])) {
                $attributes['tindakan_disarankan'] = trim((string) $attributes['tindakan_disarankan']);
            }

            $ambang->update($attributes);
            $this->renumber();
            $ambang->refresh();

            $this->auditService->log(
                $actorId,
                'update',
                'ambang_poin',
                $ambang->id,
                $before,
                $this->snapshot($ambang),
                $ip,
                $userAgent,
            );

            return $ambang;
        });
    }

    public function delete(AmbangPoin $ambang, int $actorId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($ambang, $actorId, $ip, $userAgent): void {
            $before = $this->snapshot($ambang);
            $ambangId = $ambang->id;
            $ambang->delete();
            $this->renumber();

            $this->auditService->log(
                $actorId,
                'delete',
                'ambang_poin',
                $ambangId,
                $before,
                null,
                $ip,
                $userAgent,
            );
        });
    }

    private function renumber(): void
    {
        $urutan = 1;
        foreach (AmbangPoin::query()->orderBy('poin_min')->orderBy('id')->get() as $ambang) {
            $ambang->forceFill(['urutan' => $urutan++])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AmbangPoin $ambang): array
    {
        return [
            'id' => $ambang->id,
            'poin_min' => $ambang->poin_min,
            'tindakan_disarankan' => $ambang->tindakan_disarankan,
            'urutan' => $ambang->urutan,
        ];
    }
}
