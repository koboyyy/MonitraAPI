<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KembaliPerizinanRequest extends FormRequest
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
        return [
            'kembali_aktual' => ['sometimes', 'date'],
            'tgl_kembali_aktual' => ['sometimes', 'date'],
        ];
    }
}
