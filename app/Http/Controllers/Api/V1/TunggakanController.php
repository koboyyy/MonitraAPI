<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TunggakanIndexRequest;
use App\Http\Resources\TunggakanResource;
use App\Services\TagihanService;
use Illuminate\Http\JsonResponse;

class TunggakanController extends Controller
{
    public function __construct(private TagihanService $tagihanService) {}

    public function index(TunggakanIndexRequest $request): JsonResponse
    {
        $result = $this->tagihanService->tunggakan($request->validated());
        $tagihans = $result['tagihans'];

        return response()->json([
            'data' => TunggakanResource::collection($tagihans)->resolve($request),
            'meta' => [
                'page' => $tagihans->currentPage(),
                'per_page' => $tagihans->perPage(),
                'total' => $tagihans->total(),
                'total_sisa' => $result['total_sisa'],
            ],
        ]);
    }
}
