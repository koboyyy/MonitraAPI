<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VoidUangSakuRequest extends FormRequest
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
            'alasan' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan pembatalan wajib diisi.',
            'alasan.string' => 'Alasan pembatalan harus berupa teks.',
            'alasan.min' => 'Alasan pembatalan minimal 3 karakter.',
            'alasan.max' => 'Alasan pembatalan maksimal 1000 karakter.',
        ];
    }
}
