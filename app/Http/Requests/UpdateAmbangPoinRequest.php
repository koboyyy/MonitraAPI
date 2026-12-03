<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAmbangPoinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'poin_min' => ['sometimes', 'integer', 'min:1'],
            'tindakan_disarankan' => ['sometimes', 'string', 'max:1000'],
        ];
    }
}
