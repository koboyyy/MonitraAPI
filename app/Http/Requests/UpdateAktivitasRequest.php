<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAktivitasRequest extends FormRequest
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
            'ringkasan' => ['sometimes', 'required', 'string', 'max:2000'],
            'detail' => ['sometimes', 'nullable', 'array:surah,ayat_awal,ayat_akhir,nilai'],
            'detail.surah' => ['required_with:detail', 'integer', 'between:1,114'],
            'detail.ayat_awal' => ['required_with:detail', 'integer', 'min:1'],
            'detail.ayat_akhir' => ['required_with:detail', 'integer', 'gte:detail.ayat_awal'],
            'detail.nilai' => ['sometimes', 'integer', 'between:0,100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (array_keys($this->json()->all()) as $key) {
                    if (! in_array($key, ['ringkasan', 'detail'], true)) {
                        $validator->errors()->add($key, 'Hanya ringkasan dan detail yang dapat dikoreksi.');
                    }
                }

                if ($this->json()->all() === []) {
                    $validator->errors()->add('ringkasan', 'Minimal satu field koreksi wajib diisi.');

                    return;
                }

            },
        ];
    }
}
