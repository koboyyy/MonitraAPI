<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditService
{
    public function __construct(private Redactor $redactor) {}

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
            'sebelum' => $this->redactor->sanitizeArray($before),
            'sesudah' => $this->redactor->sanitizeArray($after),
            'ip' => $ip,
            'user_agent' => $userAgent,
        ]);
    }
}
