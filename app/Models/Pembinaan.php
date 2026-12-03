<?php

namespace App\Models;

use App\Enums\JenisPembinaan;
use App\Enums\StatusPembinaan;
use Database\Factories\PembinaanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['santri_id', 'pelanggaran_id', 'jenis', 'tanggal', 'catatan', 'petugas_id', 'status'])]
class Pembinaan extends Model
{
    /** @use HasFactory<PembinaanFactory> */
    use HasFactory;

    protected $table = 'pembinaan';

    protected function casts(): array
    {
        return [
            'jenis' => JenisPembinaan::class,
            'tanggal' => 'date',
            'status' => StatusPembinaan::class,
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function pelanggaran(): BelongsTo
    {
        return $this->belongsTo(Pelanggaran::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }
}
