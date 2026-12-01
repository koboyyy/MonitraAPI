<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UangSakuSaldoRequest extends FormRequest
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
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santris,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'santri_id.required' => 'Santri wajib dipilih.',
            'santri_id.integer' => 'ID santri harus berupa angka.',
            'santri_id.exists' => 'Santri tidak ditemukan.',
        ];
    }
}
