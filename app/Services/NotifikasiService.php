<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class NotifikasiService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @return Collection<int, Notifikasi>
     */
    public function terbaruUntukUser(User $user, int $limit = 3): Collection
    {
        return Notifikasi::query()
            ->whereBelongsTo($user)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $query = Notifikasi::query()->whereBelongsTo($user);

        if (($filters['belum_dibaca'] ?? false) === true || ($filters['belum_dibaca'] ?? null) === '1') {
            $query->where('is_read', false);
        }

        return $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                (int) ($filters['per_page'] ?? 20),
                ['*'],
                'page',
                (int) ($filters['page'] ?? 1),
            );
    }

    public function unreadCount(User $user): int
    {
        return Notifikasi::query()->whereBelongsTo($user)->where('is_read', false)->count();
    }

    public function markRead(
        User $user,
        int $notifikasiId,
        ?string $ip,
        ?string $userAgent,
    ): Notifikasi {
        return DB::transaction(function () use ($user, $notifikasiId, $ip, $userAgent): Notifikasi {
            $notifikasi = Notifikasi::query()
                ->whereBelongsTo($user)
                ->findOrFail($notifikasiId);

            if (! $notifikasi->is_read) {
                $before = ['is_read' => false, 'read_at' => null];
                $notifikasi->forceFill(['is_read' => true, 'read_at' => now()])->save();

                $this->auditService->log(
                    $user->id,
                    'update',
                    'notifikasi',
                    $notifikasi->id,
                    $before,
                    ['is_read' => true, 'read_at' => $notifikasi->read_at?->toIso8601String()],
                    $ip,
                    $userAgent,
                );
            }

            return $notifikasi->refresh();
        });
    }

    public function markAllRead(User $user, ?string $ip, ?string $userAgent): int
    {
        return DB::transaction(function () use ($user, $ip, $userAgent): int {
            $query = Notifikasi::query()->whereBelongsTo($user)->where('is_read', false);
            $updated = $query->count();

            if ($updated > 0) {
                $query->update([
                    'is_read' => true,
                    'read_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->auditService->log(
                    $user->id,
                    'update',
                    'notifikasi',
                    null,
                    ['unread_count' => $updated],
                    ['unread_count' => 0],
                    $ip,
                    $userAgent,
                );
            }

            return $updated;
        });
    }
}
