<?php

namespace App\Models;

use Database\Factories\JenisTagihanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'nominal_default', 'periodik', 'is_active'])]
class JenisTagihan extends Model
{
    /** @use HasFactory<JenisTagihanFactory> */
    use HasFactory;

    protected $table = 'jenis_tagihan';

    protected function casts(): array
    {
        return [
            'nominal_default' => 'integer',
            'periodik' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tagihans(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }
}
