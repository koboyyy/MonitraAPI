<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJenisTagihanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('jenis_tagihan');

        return [
            'nama' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('jenis_tagihan', 'nama')->ignore($id)],
            'nominal_default' => ['sometimes', 'required', 'integer', 'min:1'],
            'periodik' => ['sometimes', 'required', 'boolean'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
