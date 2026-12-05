<?php

namespace App\Models;

use App\Enums\KategoriKegiatan;
use Database\Factories\JenisKegiatanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'nama',
    'kategori',
    'hari',
    'jam_mulai',
    'jam_selesai',
    'wajib',
    'is_active',
    'kode_sistem',
])]
class JenisKegiatan extends Model
{
    /** @use HasFactory<JenisKegiatanFactory> */
    use HasFactory;

    protected $table = 'jenis_kegiatan';

    protected function casts(): array
    {
        return [
            'kategori' => KategoriKegiatan::class,
            'hari' => 'array',
            'wajib' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class, 'jenis_kegiatan_id');
    }

    public function kehadiran(): HasMany
    {
        return $this->hasMany(Kehadiran::class, 'jenis_kegiatan_id');
    }
}
