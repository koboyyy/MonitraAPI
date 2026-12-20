<?php

namespace App\Http\Requests;

use App\Models\Tagihan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTagihanRequest extends FormRequest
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
            'nominal' => ['sometimes', 'required', 'integer', 'min:1'],
            'jatuh_tempo' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('nominal') || ! $this->has('nominal')) {
                    return;
                }

                $tagihan = Tagihan::query()->find($this->integer('tagihan'));

                if ($tagihan !== null
                    && $this->integer('nominal') !== (int) $tagihan->jenisTagihan->nominal_default
                    && blank($this->input('keterangan'))) {
                    $validator->errors()->add('keterangan', 'Keterangan wajib diisi saat nominal tagihan diubah.');
                }
            },
        ];
    }
}
