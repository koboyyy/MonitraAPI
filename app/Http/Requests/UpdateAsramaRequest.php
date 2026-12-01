<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAsramaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('asramas', 'nama')->ignore($this->route('asrama'))],
            'kapasitas' => ['sometimes', 'required', 'integer', 'min:1', 'max:65535'],
            'musyrif_id' => ['sometimes', 'nullable', 'integer', 'exists:ustadzs,id'],
        ];
    }
}
