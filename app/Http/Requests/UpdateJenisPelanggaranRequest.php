<?php

namespace App\Http\Requests;

use App\Enums\KategoriPelanggaran;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJenisPelanggaranRequest extends FormRequest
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
        $id = (int) $this->route('jenis_pelanggaran');

        return [
            'nama' => ['sometimes', 'string', 'max:255', Rule::unique('jenis_pelanggaran', 'nama')->ignore($id)],
            'kategori' => ['sometimes', Rule::enum(KategoriPelanggaran::class)],
            'poin' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
