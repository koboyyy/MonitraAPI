<?php

namespace App\Http\Requests;

use App\Enums\JenisKelamin;
use App\Enums\StatusSantri;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSantriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nis' => ['required', 'string', 'max:50', Rule::unique('santris', 'nis')],
            'nama' => ['required', 'string', 'max:255'],
            'jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tgl_lahir' => ['sometimes', 'nullable', 'date'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'asrama_id' => ['required', 'integer', 'exists:asramas,id'],
            'wali_id' => ['required', 'integer', 'exists:walis,id'],
            'tgl_masuk' => ['required', 'date'],
            'status' => ['sometimes', Rule::enum(StatusSantri::class)],
        ];
    }

    public function attributes(): array
    {
        return [
            'nis' => 'NIS',
            'nama' => 'nama',
            'kelas_id' => 'kelas',
            'wali_id' => 'wali',
        ];
    }
}
