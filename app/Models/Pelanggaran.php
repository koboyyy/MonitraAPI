<?php

namespace App\Models;

use Database\Factories\PelanggaranFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['santri_id', 'jenis_pelanggaran_id', 'tanggal', 'deskripsi', 'poin', 'dicatat_oleh'])]
class Pelanggaran extends Model
{
    /** @use HasFactory<PelanggaranFactory> */
    use HasFactory;

    protected $table = 'pelanggaran';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'poin' => 'integer',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function jenisPelanggaran(): BelongsTo
    {
        return $this->belongsTo(JenisPelanggaran::class, 'jenis_pelanggaran_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function pembinaans(): HasMany
    {
        return $this->hasMany(Pembinaan::class, 'pelanggaran_id');
    }
}
