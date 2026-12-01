<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotifikasiIndexRequest;
use App\Http\Resources\NotifikasiResource;
use App\Services\NotifikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    public function __construct(private NotifikasiService $notifikasiService) {}

    public function index(NotifikasiIndexRequest $request): JsonResponse
    {
        $notifikasis = $this->notifikasiService->list($request->user(), $request->validated());

        return response()->json([
            'data' => NotifikasiResource::collection($notifikasis)->resolve($request),
            'meta' => [
                'page' => $notifikasis->currentPage(),
                'per_page' => $notifikasis->perPage(),
                'total' => $notifikasis->total(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ['count' => $this->notifikasiService->unreadCount($request->user())],
        ]);
    }

    public function markRead(Request $request, int $notifikasi): NotifikasiResource
    {
        return new NotifikasiResource($this->notifikasiService->markRead(
            $request->user(),
            $notifikasi,
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'updated' => $this->notifikasiService->markAllRead(
                    $request->user(),
                    $request->ip(),
                    $request->userAgent(),
                ),
            ],
        ]);
    }
}
