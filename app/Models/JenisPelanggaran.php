<?php

namespace App\Models;

use App\Enums\KategoriPelanggaran;
use Database\Factories\JenisPelanggaranFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'kategori', 'poin', 'is_active'])]
class JenisPelanggaran extends Model
{
    /** @use HasFactory<JenisPelanggaranFactory> */
    use HasFactory;

    protected $table = 'jenis_pelanggaran';

    protected function casts(): array
    {
        return [
            'kategori' => KategoriPelanggaran::class,
            'poin' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function pelanggarans(): HasMany
    {
        return $this->hasMany(Pelanggaran::class, 'jenis_pelanggaran_id');
    }
}
