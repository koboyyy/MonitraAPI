<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'key', 'endpoint', 'response_status', 'response_body', 'created_at'])]
class IdempotencyKey extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
