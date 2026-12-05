<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditLogIndexRequest;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;

class AuditLogController extends Controller
{
    public function index(AuditLogIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = AuditLog::query()->with('user:id,name,username');

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (isset($filters['aksi'])) {
            $query->where('aksi', $filters['aksi']);
        }
        if (isset($filters['entitas'])) {
            $query->where('entitas', $filters['entitas']);
        }
        if (isset($filters['entitas_id'])) {
            $query->where('entitas_id', $filters['entitas_id']);
        }
        if (isset($filters['dari'])) {
            $query->whereDate('created_at', '>=', $filters['dari']);
        }
        if (isset($filters['sampai'])) {
            $query->whereDate('created_at', '<=', $filters['sampai']);
        }

        $logs = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        $data = $logs->getCollection()->map(fn (AuditLog $log): array => [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'aksi' => $log->aksi,
            'entitas' => $log->entitas,
            'entitas_id' => $log->entitas_id,
            'sebelum' => $log->sebelum,
            'sesudah' => $log->sesudah,
            'ip' => $log->ip,
            'user_agent' => $log->user_agent,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
