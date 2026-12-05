<?php

namespace App\Http\Requests;

use App\Enums\JenisPerizinan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'santri_id' => ['sometimes', 'integer', 'exists:santris,id'],
            'jenis' => ['required', Rule::enum(JenisPerizinan::class)],
            'alasan' => ['required', 'string', 'max:1000'],
            'mulai_pada' => ['sometimes', 'date'],
            'selesai_pada' => ['sometimes', 'date'],
            'tgl_mulai' => ['sometimes', 'date'],
            'tgl_rencana_kembali' => ['sometimes', 'date'],
            'lampiran' => ['sometimes', 'file', 'mimes:jpg,jpeg,png,pdf', 'extensions:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('santri_id') && $this->route('santri') === null) {
                    $validator->errors()->add('santri_id', 'Santri wajib dipilih.');
                }
            },
            function (Validator $validator): void {
                if (! $this->filled('mulai_pada') && ! $this->filled('tgl_mulai')) {
                    $validator->errors()->add('mulai_pada', 'Waktu mulai wajib diisi.');
                }
                if (! $this->filled('selesai_pada') && ! $this->filled('tgl_rencana_kembali')) {
                    $validator->errors()->add('selesai_pada', 'Waktu selesai wajib diisi.');
                }
            },
        ];
    }
}
