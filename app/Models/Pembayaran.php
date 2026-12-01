<?php

namespace App\Models;

use App\Enums\MetodePembayaran;
use Database\Factories\PembayaranFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tagihan_id',
    'no_kuitansi',
    'tgl_bayar',
    'jumlah',
    'metode',
    'bukti_path',
    'dicatat_oleh',
    'is_void',
    'void_reason',
    'void_by',
    'void_at',
])]
class Pembayaran extends Model
{
    /** @use HasFactory<PembayaranFactory> */
    use HasFactory;

    protected $table = 'pembayaran';

    protected function casts(): array
    {
        return [
            'tgl_bayar' => 'date',
            'jumlah' => 'integer',
            'metode' => MetodePembayaran::class,
            'is_void' => 'boolean',
            'void_at' => 'datetime',
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class);
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function petugasVoid(): BelongsTo
    {
        return $this->belongsTo(User::class, 'void_by');
    }
}
