<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SantriImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,xlsx,xls', 'max:2048'],
            'preview' => ['sometimes', 'boolean'],
        ];
    }
}
