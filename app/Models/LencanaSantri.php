<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'santri_id',
    'ambang',
    'diraih_pada',
])]
class LencanaSantri extends Model
{
    protected $table = 'lencana_santri';

    protected function casts(): array
    {
        return [
            'ambang' => 'integer',
            'diraih_pada' => 'date',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }
}
