<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAsramaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255', Rule::unique('asramas', 'nama')],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:65535'],
            'musyrif_id' => ['sometimes', 'nullable', 'integer', 'exists:ustadzs,id'],
        ];
    }
}
