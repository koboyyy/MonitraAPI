<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'streak_sekarang',
    'streak_terpanjang',
    'tanggal_mulai_streak',
    'terakhir_terpenuhi',
    'status',
    'dihitung_sampai',
])]
class StreakSantri extends Model
{
    use HasFactory;

    protected $table = 'streak_santri';

    protected function casts(): array
    {
        return [
            'streak_sekarang' => 'integer',
            'streak_terpanjang' => 'integer',
            'tanggal_mulai_streak' => 'date',
            'terakhir_terpenuhi' => 'date',
            'dihitung_sampai' => 'date',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }
}
