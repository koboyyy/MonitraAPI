<?php

namespace App\Http\Requests;

use App\Enums\JenisKelamin;
use App\Enums\StatusSantri;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSantriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nis' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('santris', 'nis')->ignore($this->route('santri'))],
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'jenis_kelamin' => ['sometimes', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tgl_lahir' => ['sometimes', 'nullable', 'date'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'kelas_id' => ['sometimes', 'required', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['sometimes', 'required', 'integer', 'exists:asramas,id'],
            'wali_id' => ['sometimes', 'required', 'integer', 'exists:walis,id'],
            'tgl_masuk' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', Rule::enum(StatusSantri::class)],
        ];
    }
}
