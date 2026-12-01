<?php

namespace App\Models;

use Database\Factories\KelasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'tingkat'])]
class Kelas extends Model
{
    /** @use HasFactory<KelasFactory> */
    use HasFactory;

    public function santris(): HasMany
    {
        return $this->hasMany(Santri::class);
    }

    public function ustadzs(): BelongsToMany
    {
        return $this->belongsToMany(Ustadz::class, 'ustadz_kelas')->withTimestamps();
    }
}
