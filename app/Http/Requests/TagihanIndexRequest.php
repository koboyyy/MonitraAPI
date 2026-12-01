<?php

namespace App\Http\Requests;

use App\Enums\StatusTagihan;
use Illuminate\Foundation\Http\FormRequest;

class TagihanIndexRequest extends FormRequest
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
            'santri_id' => ['sometimes', 'integer', 'exists:santris,id'],
            'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'periode' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', array_map(
                fn (StatusTagihan $status): string => $status->value,
                StatusTagihan::cases(),
            ))],
            'jenis_tagihan_id' => ['sometimes', 'integer', 'exists:jenis_tagihan,id'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
