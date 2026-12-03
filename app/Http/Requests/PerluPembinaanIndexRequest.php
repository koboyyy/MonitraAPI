<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PerluPembinaanIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'integer', 'exists:asramas,id'],
            'tahun_ajaran' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
        ];
    }
}
