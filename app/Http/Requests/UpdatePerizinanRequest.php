<?php

namespace App\Http\Requests;

use App\Enums\JenisPerizinan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePerizinanRequest extends FormRequest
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
            'jenis' => ['sometimes', Rule::enum(JenisPerizinan::class)],
            'alasan' => ['sometimes', 'required', 'string', 'max:2000'],
            'tgl_mulai' => ['sometimes', 'date_format:Y-m-d'],
            'tgl_rencana_kembali' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->exists('jenis')
                    && ! $this->exists('alasan')
                    && ! $this->exists('tgl_mulai')
                    && ! $this->exists('tgl_rencana_kembali')) {
                    $validator->errors()->add('perizinan', 'Minimal satu data perizinan harus diubah.');
                }
            },
        ];
    }
}
