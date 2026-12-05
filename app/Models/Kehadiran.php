<?php

namespace App\Models;

use App\Enums\StatusKehadiran;
use Database\Factories\KehadiranFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'jenis_kegiatan_id',
    'tanggal',
    'status',
    'menit_terlambat',
    'catatan',
    'dicatat_oleh',
    'perizinan_id',
])]
class Kehadiran extends Model
{
    protected $table = 'kehadiran';

    /** @use HasFactory<KehadiranFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'status' => StatusKehadiran::class,
            'menit_terlambat' => 'integer',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function jenisKegiatan(): BelongsTo
    {
        return $this->belongsTo(JenisKegiatan::class, 'jenis_kegiatan_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
