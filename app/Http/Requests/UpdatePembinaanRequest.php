<?php

namespace App\Http\Requests;

use App\Enums\JenisPembinaan;
use App\Enums\StatusPembinaan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePembinaanRequest extends FormRequest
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
            'pelanggaran_id' => ['sometimes', 'nullable', 'integer', 'exists:pelanggaran,id'],
            'jenis' => ['sometimes', Rule::enum(JenisPembinaan::class)],
            'tanggal' => ['sometimes', 'date_format:Y-m-d'],
            'catatan' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::enum(StatusPembinaan::class)],
        ];
    }
}
