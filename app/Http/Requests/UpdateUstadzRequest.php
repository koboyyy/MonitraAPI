<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUstadzRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'no_hp' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^(?:08\d{8,11}|\+628\d{8,11})$/'],
            'jabatan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kelas_ids' => ['sometimes', 'array'],
            'kelas_ids.*' => ['integer', 'distinct', 'exists:kelas,id'],
            'asrama_ids' => ['sometimes', 'array'],
            'asrama_ids.*' => ['integer', 'distinct', 'exists:asramas,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'no_hp.regex' => 'Nomor HP harus berformat 08 atau +62.',
        ];
    }
}
