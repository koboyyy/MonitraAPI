<?php

namespace App\Http\Requests;

use App\Enums\JenisPerizinan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePerizinanRequest extends FormRequest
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
            'santri_id' => ['required', 'integer', 'exists:santris,id'],
            'jenis' => ['required', Rule::enum(JenisPerizinan::class)],
            'alasan' => ['required', 'string', 'max:2000'],
            'tgl_mulai' => ['required', 'date_format:Y-m-d'],
            'tgl_rencana_kembali' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
