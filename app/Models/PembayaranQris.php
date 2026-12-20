<?php

namespace App\Models;

use App\Enums\StatusPembayaranQris;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PembayaranQris extends Model
{
    use HasFactory;

    protected $table = 'pembayaran_qris';

    protected $fillable = [
        'tagihan_id',
        'santri_id',
        'user_id',
        'reference',
        'jumlah',
        'status',
        'qr_payload',
        'expires_at',
        'paid_at',
        'pembayaran_id',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'status' => StatusPembayaranQris::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class);
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }
}
