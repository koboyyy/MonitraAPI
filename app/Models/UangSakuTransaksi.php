<?php

namespace App\Models;

use App\Enums\TipeUangSaku;
use Database\Factories\UangSakuTransaksiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'tipe',
    'jumlah',
    'saldo_setelah',
    'tanggal',
    'keterangan',
    'dicatat_oleh',
    'is_void',
    'void_reason',
    'void_by',
    'void_at',
])]
class UangSakuTransaksi extends Model
{
    /** @use HasFactory<UangSakuTransaksiFactory> */
    use HasFactory;

    protected $table = 'uang_saku_transaksi';

    protected function casts(): array
    {
        return [
            'tipe' => TipeUangSaku::class,
            'jumlah' => 'integer',
            'saldo_setelah' => 'integer',
            'tanggal' => 'date',
            'is_void' => 'boolean',
            'void_at' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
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
