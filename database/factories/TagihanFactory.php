<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\StatusTagihan;
use App\Models\JenisTagihan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tagihan>
 */
class TagihanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'santri_id' => Santri::factory(),
            'jenis_tagihan_id' => JenisTagihan::factory(),
            'periode' => null,
            'nominal' => 100000,
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'status' => StatusTagihan::Belum,
            'keterangan' => null,
            'dibuat_oleh' => User::factory()->state(['role' => Role::Bendahara]),
        ];
    }
}
