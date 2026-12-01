<?php

namespace App\Http\Resources;

use App\Models\Santri;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SantriSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{profil: Santri, ringkasan: array<string, mixed>} $summary */
        $summary = $this->resource;

        return [
            'profil' => SantriResource::make($summary['profil'])->resolve($request),
            'ringkasan' => $summary['ringkasan'],
        ];
    }
}
