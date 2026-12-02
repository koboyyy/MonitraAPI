<?php

namespace App\Http\Requests;

use App\Enums\StatusKehadiran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class KehadiranIndexRequest extends FormRequest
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
            'jenis_kegiatan_id' => ['sometimes', 'integer', 'exists:jenis_kegiatan,id'],
            'status' => ['sometimes', Rule::enum(StatusKehadiran::class)],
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
