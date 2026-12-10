<?php

namespace App\Models;

use Database\Factories\WaliFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'nama', 'no_hp', 'alamat', 'pekerjaan'])]
class Wali extends Model
{
    /** @use HasFactory<WaliFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function additionalAccounts(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'wali_accounts')->withTimestamps();
    }

    public function santris(): HasMany
    {
        return $this->hasMany(Santri::class);
    }
}
