<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StreakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bulan' => ['sometimes', 'nullable', 'date_format:Y-m'],
        ];
    }
}
