<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWaliRequest extends FormRequest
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
            'alamat' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'pekerjaan' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'no_hp.regex' => 'Nomor HP harus berformat 08 atau +62.',
        ];
    }
}
