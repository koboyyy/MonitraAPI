<?php

namespace App\Http\Requests;

use App\Enums\JenisPembinaan;
use App\Enums\StatusPembinaan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePembinaanRequest extends FormRequest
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
            'santri_id' => ['required', 'integer', 'exists:santris,id'],
            'pelanggaran_id' => ['nullable', 'integer', 'exists:pelanggaran,id'],
            'jenis' => ['required', Rule::enum(JenisPembinaan::class)],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::enum(StatusPembinaan::class)],
        ];
    }
}
