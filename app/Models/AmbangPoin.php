<?php

namespace App\Models;

use Database\Factories\AmbangPoinFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['poin_min', 'tindakan_disarankan', 'urutan'])]
class AmbangPoin extends Model
{
    /** @use HasFactory<AmbangPoinFactory> */
    use HasFactory;

    protected $table = 'ambang_poin';

    protected function casts(): array
    {
        return [
            'poin_min' => 'integer',
            'urutan' => 'integer',
        ];
    }
}
