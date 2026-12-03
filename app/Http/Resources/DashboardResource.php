<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     role: string,
         *     periode: array{hari_ini: string, bulan_ini_dari: string, bulan_ini_sampai: string},
         *     kartu: array<string, mixed>,
         *     grafik: array<string, mixed>,
         *     diperbarui_pada: string,
         * } $dashboard */
        $dashboard = $this->resource;

        return [
            'role' => $dashboard['role'],
            'periode' => $dashboard['periode'],
            'kartu' => $dashboard['kartu'],
            'grafik' => $dashboard['grafik'],
            'diperbarui_pada' => $dashboard['diperbarui_pada'],
        ];
    }
}
