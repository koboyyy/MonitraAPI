<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\StatusSantri;
use Database\Factories\SantriFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'nis',
    'nama',
    'jenis_kelamin',
    'tempat_lahir',
    'tgl_lahir',
    'alamat',
    'kelas_id',
    'asrama_id',
    'wali_id',
    'tgl_masuk',
    'status',
    'foto_path',
])]
class Santri extends Model
{
    /** @use HasFactory<SantriFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'jenis_kelamin' => JenisKelamin::class,
            'tgl_lahir' => 'date',
            'tgl_masuk' => 'date',
            'status' => StatusSantri::class,
        ];
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    public function asrama(): BelongsTo
    {
        return $this->belongsTo(Asrama::class);
    }

    public function wali(): BelongsTo
    {
        return $this->belongsTo(Wali::class);
    }

    public function tagihans(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class);
    }

    public function kehadiran(): HasMany
    {
        return $this->hasMany(Kehadiran::class);
    }

    public function perizinan(): HasMany
    {
        return $this->hasMany(Perizinan::class);
    }

    public function uangSakuTransaksis(): HasMany
    {
        return $this->hasMany(UangSakuTransaksi::class, 'santri_id');
    }

    public function pelanggarans(): HasMany
    {
        return $this->hasMany(Pelanggaran::class, 'santri_id');
    }

    public function pembinaans(): HasMany
    {
        return $this->hasMany(Pembinaan::class, 'santri_id');
    }

    public function streak(): HasOne
    {
        return $this->hasOne(StreakSantri::class, 'santri_id');
    }

    public function lencanas(): HasMany
    {
        return $this->hasMany(LencanaSantri::class, 'santri_id');
    }

    public function raporMingguans(): HasMany
    {
        return $this->hasMany(RaporMingguan::class, 'santri_id');
    }
}
