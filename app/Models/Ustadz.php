<?php

namespace App\Models;

use Database\Factories\UstadzFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'nama', 'no_hp', 'jabatan'])]
class Ustadz extends Model
{
    /** @use HasFactory<UstadzFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kelas(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'ustadz_kelas')->withTimestamps();
    }

    public function asramas(): HasMany
    {
        return $this->hasMany(Asrama::class, 'musyrif_id');
    }
}
