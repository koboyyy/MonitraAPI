<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditService
{
    public function log(
        ?int $userId,
        string $action,
        string $entity,
        int|string|null $entityId,
        ?array $before,
        ?array $after,
        ?string $ip,
        ?string $userAgent,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => $userId,
            'aksi' => $action,
            'entitas' => $entity,
            'entitas_id' => $entityId === null ? null : (string) $entityId,
            'sebelum' => $this->sanitize($before),
            'sesudah' => $this->sanitize($after),
            'ip' => $ip,
            'user_agent' => $userAgent,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $safe = [];

        foreach ($values as $key => $value) {
            if (preg_match('/password|token|secret|hash/i', (string) $key) === 1) {
                continue;
            }

            $safe[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $safe;
    }
}
