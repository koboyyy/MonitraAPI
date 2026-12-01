<?php

namespace App\Models;

use App\Enums\JenisPerizinan;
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
    'tgl_berangkat_aktual',
    'tgl_kembali_aktual',
    'status',
    'diajukan_oleh',
    'disetujui_oleh',
    'catatan_keputusan',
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
            'tgl_mulai' => 'date',
            'tgl_rencana_kembali' => 'date',
            'tgl_berangkat_aktual' => 'datetime',
            'tgl_kembali_aktual' => 'datetime',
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
}
