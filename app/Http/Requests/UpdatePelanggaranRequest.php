<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePelanggaranRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'jenis_pelanggaran_id' => ['sometimes', 'integer', 'exists:jenis_pelanggaran,id'],
            'tanggal' => ['sometimes', 'date_format:Y-m-d'],
            'deskripsi' => ['sometimes', 'string', 'max:2000'],
        ];
    }
}
