<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

class SistemController extends Controller
{
    public function statusBackup(): JsonResponse
    {
        $backupDirectory = storage_path('app/backups');
        $files = collect(is_dir($backupDirectory) ? File::files($backupDirectory) : [])
            ->filter(fn (\SplFileInfo $file): bool => $file->getExtension() === 'zip')
            ->map(function ($file): array {
                $absolute = $file->getPathname();

                return [
                    'path' => $path,
                    'time' => Carbon::createFromTimestamp(File::lastModified($absolute))->timezone('Asia/Jakarta'),
                    'size' => File::size($absolute),
                ];
            })
            ->sortByDesc('time')
            ->values();

        $latest = $files->first();
        $status = $latest === null
            ? 'terlambat'
            : ($latest['time']->diffInHours(now()->timezone('Asia/Jakarta')) > 26 ? 'terlambat' : 'ok');
        $latestTime = $latest['time'] ?? null;
        $latestSize = $latest['size'] ?? 0;

        return response()->json([
            'data' => [
                'terakhir' => $latestTime?->toIso8601String(),
                'ukuran' => $latestSize,
                'jumlah' => $files->count(),
                'status' => $status,
            ],
        ]);
    }
}
