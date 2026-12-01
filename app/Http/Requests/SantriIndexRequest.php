<?php

namespace App\Http\Requests;

use App\Enums\StatusSantri;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SantriIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'integer', 'exists:asramas,id'],
            'status' => ['sometimes', Rule::enum(StatusSantri::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', Rule::in([
                'id', '-id', 'nis', '-nis', 'nama', '-nama', 'tgl_masuk', '-tgl_masuk', 'status', '-status',
                'created_at', '-created_at',
            ])],
        ];
    }
}
