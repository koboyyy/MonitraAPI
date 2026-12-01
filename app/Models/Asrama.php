<?php

namespace App\Models;

use Database\Factories\AsramaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'kapasitas', 'musyrif_id'])]
class Asrama extends Model
{
    /** @use HasFactory<AsramaFactory> */
    use HasFactory;

    public function santris(): HasMany
    {
        return $this->hasMany(Santri::class);
    }

    public function musyrif(): BelongsTo
    {
        return $this->belongsTo(Ustadz::class, 'musyrif_id');
    }
}
