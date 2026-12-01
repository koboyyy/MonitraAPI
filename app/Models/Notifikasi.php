<?php

namespace App\Models;

use App\Enums\PushStatus;
use App\Enums\TipeNotifikasi;
use Database\Factories\NotifikasiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'tipe',
    'judul',
    'isi',
    'ref_type',
    'ref_id',
    'is_read',
    'read_at',
    'push_status',
])]
class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    /** @use HasFactory<NotifikasiFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'tipe' => TipeNotifikasi::class,
            'ref_id' => 'integer',
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'push_status' => PushStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Notifikasi $notifikasi): void {
            $tipe = $notifikasi->tipe;
            $tipeValue = $tipe instanceof TipeNotifikasi ? $tipe->value : $tipe;

            $notifikasi->dedup_key = hash('sha256', json_encode([
                (int) $notifikasi->user_id,
                $tipeValue,
                $notifikasi->ref_type,
                $notifikasi->ref_id === null ? null : (int) $notifikasi->ref_id,
            ], JSON_THROW_ON_ERROR));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
