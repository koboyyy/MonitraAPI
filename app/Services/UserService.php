<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ConflictException;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

class UserService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = User::query();

        if (isset($filters['q'])) {
            $query->where(function ($query) use ($filters): void {
                $query->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('username', 'like', '%'.$filters['q'].'%')
                    ->orWhere('email', 'like', '%'.$filters['q'].'%');
            });
        }

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        return $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): User
    {
        $user = User::query()->create([
            ...$attributes,
            'must_change_password' => true,
        ]);

        $this->auditService->log(
            $actorId,
            'create',
            'users',
            $user->id,
            null,
            $this->snapshot($user),
            $ip,
            $userAgent,
        );

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        User $user,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): User {
        $this->ensureManagedUser($user);
        $before = $this->snapshot($user);
        $user->fill($attributes)->save();

        $this->auditService->log(
            $actorId,
            'update',
            'users',
            $user->id,
            $before,
            $this->snapshot($user),
            $ip,
            $userAgent,
        );

        return $user->refresh();
    }

    /**
     * @return array{temporary_password: string, user: User}
     */
    public function resetPassword(User $user, int $actorId, ?string $ip, ?string $userAgent): array
    {
        $this->ensureManagedUser($user);
        $before = ['must_change_password' => $user->must_change_password];
        $temporaryPassword = 'A'.random_int(0, 9).Str::random(12);

        $user->forceFill([
            'password' => $temporaryPassword,
            'must_change_password' => true,
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->save();
        $user->tokens()->delete();

        $this->auditService->log(
            $actorId,
            'update',
            'users',
            $user->id,
            $before,
            ['must_change_password' => true],
            $ip,
            $userAgent,
        );

        return [
            'temporary_password' => $temporaryPassword,
            'user' => $user->refresh(),
        ];
    }

    public function setStatus(
        User $user,
        bool $isActive,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): User {
        $this->ensureManagedUser($user);

        if (! $isActive && $user->id === $actorId) {
            throw new ConflictException(__('api.users.cannot_disable_self'));
        }

        $before = ['is_active' => $user->is_active];
        $user->forceFill(['is_active' => $isActive])->save();

        if (! $isActive) {
            $user->tokens()->delete();
        }

        $this->auditService->log(
            $actorId,
            'update',
            'users',
            $user->id,
            $before,
            ['is_active' => $isActive],
            $ip,
            $userAgent,
        );

        return $user->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role instanceof Role ? $user->role->value : $user->role,
            'is_active' => $user->is_active,
            'must_change_password' => $user->must_change_password,
        ];
    }

    private function ensureManagedUser(User $user): void
    {
        if ($user->role === Role::Wali) {
            throw (new ModelNotFoundException)->setModel(User::class, [$user->getKey()]);
        }
    }
}
