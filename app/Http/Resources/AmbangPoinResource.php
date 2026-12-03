<?php

namespace App\Http\Resources;

use App\Models\AmbangPoin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AmbangPoinResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AmbangPoin $ambang */
        $ambang = $this->resource;

        return [
            'id' => $ambang->id,
            'poin_min' => $ambang->poin_min,
            'tindakan_disarankan' => $ambang->tindakan_disarankan,
            'urutan' => $ambang->urutan,
            'created_at' => $ambang->created_at?->toIso8601String(),
            'updated_at' => $ambang->updated_at?->toIso8601String(),
        ];
    }
}
