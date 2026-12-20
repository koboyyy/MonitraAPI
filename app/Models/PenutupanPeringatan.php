<?php

namespace App\Models;

use Database\Factories\PenutupanPeringatanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'tahun_ajaran',
    'poin_snapshot',
    'ambang_poin_id',
    'poin_min_snapshot',
    'tindakan_snapshot',
    'ditutup_oleh',
    'ditutup_pada',
])]
class PenutupanPeringatan extends Model
{
    /** @use HasFactory<PenutupanPeringatanFactory> */
    use HasFactory;

    protected $table = 'penutupan_peringatan';

    protected function casts(): array
    {
        return [
            'tahun_ajaran' => 'integer',
            'poin_snapshot' => 'integer',
            'poin_min_snapshot' => 'integer',
            'ditutup_pada' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    public function ambangPoin(): BelongsTo
    {
        return $this->belongsTo(AmbangPoin::class);
    }

    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }
}
