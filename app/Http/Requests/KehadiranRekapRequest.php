<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class KehadiranRekapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'santri_id' => ['sometimes', 'integer', 'exists:santris,id'],
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'integer', 'exists:asramas,id'],
            'jenis_kegiatan_id' => ['sometimes', 'integer', 'exists:jenis_kegiatan,id'],
            'dari' => ['sometimes', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'date_format:Y-m-d'],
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
