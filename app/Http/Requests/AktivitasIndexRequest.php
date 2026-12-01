<?php

namespace App\Http\Requests;

use App\Enums\KategoriKegiatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AktivitasIndexRequest extends FormRequest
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'santri_id' => ['sometimes', 'integer', 'exists:santris,id'],
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'jenis_kegiatan_id' => ['sometimes', 'integer', 'exists:jenis_kegiatan,id'],
            'kategori' => ['sometimes', Rule::enum(KategoriKegiatan::class)],
            'dari' => ['sometimes', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('dari') && $this->filled('sampai') && $this->input('sampai') < $this->input('dari')) {
                    $validator->errors()->add('sampai', 'Tanggal sampai harus sama atau setelah tanggal dari.');
                }
            },
        ];
    }
}
