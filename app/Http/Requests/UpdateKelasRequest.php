<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKelasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('kelas', 'nama')->ignore($this->route('kelas'))],
            'tingkat' => ['sometimes', 'required', 'string', 'max:100'],
        ];
    }
}
