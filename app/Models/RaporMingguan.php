<?php

namespace App\Models;

use App\Enums\StatusRaporMingguan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporMingguan extends Model
{
    use HasFactory;

    protected $table = 'rapor_mingguan';

    protected function casts(): array
    {
        return [
            'dijadwalkan_pada' => 'datetime',
            'status' => StatusRaporMingguan::class,
            'data' => 'array',
            'versi_skema' => 'integer',
            'dikirim_pada' => 'datetime',
        ];
    }

    protected $fillable = [
        'santri_id',
        'periode_mulai',
        'periode_selesai',
        'dijadwalkan_pada',
        'status',
        'catatan_ustadz',
        'catatan_oleh',
        'data',
        'versi_skema',
        'dikirim_pada',
        'dikirim_oleh',
        'notifikasi_id',
    ];

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'catatan_oleh');
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikirim_oleh');
    }

    public function notifikasi(): BelongsTo
    {
        return $this->belongsTo(Notifikasi::class);
    }
}
