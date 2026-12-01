<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BatalTagihanRequest;
use App\Http\Requests\StoreMassalTagihanRequest;
use App\Http\Requests\StoreTagihanRequest;
use App\Http\Requests\TagihanIndexRequest;
use App\Http\Requests\UpdateTagihanRequest;
use App\Http\Resources\TagihanResource;
use App\Services\TagihanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagihanController extends Controller
{
    public function __construct(private TagihanService $tagihanService) {}

    public function index(TagihanIndexRequest $request): JsonResponse
    {
        $tagihans = $this->tagihanService->list($request->validated(), $request->user());

        return response()->json([
            'data' => TagihanResource::collection($tagihans)->resolve($request),
            'meta' => [
                'page' => $tagihans->currentPage(),
                'per_page' => $tagihans->perPage(),
                'total' => $tagihans->total(),
            ],
        ]);
    }

    public function show(Request $request, int $tagihan): TagihanResource
    {
        return new TagihanResource($this->tagihanService->find($tagihan, $request->user()));
    }

    public function store(StoreTagihanRequest $request): JsonResponse
    {
        $tagihan = $this->tagihanService->create(
            $request->validated(),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return TagihanResource::make($tagihan)->response()->setStatusCode(201);
    }

    public function update(UpdateTagihanRequest $request, int $tagihan): TagihanResource
    {
        $updated = $this->tagihanService->update(
            $this->tagihanService->find($tagihan, $request->user()),
            $request->validated(),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new TagihanResource($updated);
    }

    public function massal(StoreMassalTagihanRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->tagihanService->createMassal(
                $request->validated(),
                (int) $request->user()->id,
                $request->ip(),
                $request->userAgent(),
            ),
        ], 201);
    }

    public function batal(BatalTagihanRequest $request, int $tagihan): TagihanResource
    {
        $cancelled = $this->tagihanService->cancel(
            $this->tagihanService->find($tagihan, $request->user()),
            $request->validated('alasan'),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new TagihanResource($cancelled);
    }
}
