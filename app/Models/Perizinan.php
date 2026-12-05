<?php

namespace App\Models;

use App\Enums\JenisPerizinan;
use App\Enums\RealisasiPerizinan;
use App\Enums\StatusPerizinan;
use Database\Factories\PerizinanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'jenis',
    'alasan',
    'tgl_mulai',
    'tgl_rencana_kembali',
    'mulai_pada',
    'selesai_pada',
    'realisasi',
    'tgl_berangkat_aktual',
    'tgl_kembali_aktual',
    'status',
    'diajukan_oleh',
    'disetujui_oleh',
    'diputuskan_oleh',
    'diputuskan_pada',
    'catatan_keputusan',
    'lampiran_path',
    'dibatalkan_oleh',
    'dibatalkan_pada',
    'alasan_pembatalan',
])]
class Perizinan extends Model
{
    protected $table = 'perizinan';

    /** @use HasFactory<PerizinanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'jenis' => JenisPerizinan::class,
            'status' => StatusPerizinan::class,
            'realisasi' => RealisasiPerizinan::class,
            'tgl_mulai' => 'date',
            'tgl_rencana_kembali' => 'date',
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
            'tgl_berangkat_aktual' => 'datetime',
            'tgl_kembali_aktual' => 'datetime',
            'diputuskan_pada' => 'datetime',
            'dibatalkan_pada' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function diajukanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function disetujuiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    public function diputuskanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    public function dibatalkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }
}
