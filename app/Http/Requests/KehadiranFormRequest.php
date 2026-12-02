<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class KehadiranFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis_kegiatan_id' => ['required', 'integer', 'exists:jenis_kegiatan,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'integer', 'exists:asramas,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('tanggal') > now()->toDateString()) {
                    $validator->errors()->add('tanggal', 'Tanggal kehadiran tidak boleh di masa depan.');
                }
            },
        ];
    }
}
