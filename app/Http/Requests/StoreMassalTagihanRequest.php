<?php

namespace App\Http\Requests;

use App\Models\JenisTagihan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMassalTagihanRequest extends FormRequest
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
            'kelas_id' => ['sometimes', 'nullable', 'integer', 'exists:kelas,id'],
            'jenis_tagihan_id' => ['required', 'integer', 'exists:jenis_tagihan,id'],
            'periode' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'nominal' => ['sometimes', 'integer', 'min:1'],
            'jatuh_tempo' => ['required', 'date_format:Y-m-d'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['jenis_tagihan_id', 'nominal', 'periode'])) {
                    return;
                }

                $jenisTagihan = JenisTagihan::query()->find($this->integer('jenis_tagihan_id'));

                if ($jenisTagihan === null) {
                    return;
                }

                if ($jenisTagihan->periodik && blank($this->input('periode'))) {
                    $validator->errors()->add('periode', 'Periode wajib diisi untuk jenis tagihan periodik.');
                }

                if (! $jenisTagihan->periodik && filled($this->input('periode'))) {
                    $validator->errors()->add('periode', 'Periode hanya dapat diisi untuk jenis tagihan periodik.');
                }

                if ($this->has('nominal')
                    && $this->integer('nominal') !== (int) $jenisTagihan->nominal_default
                    && blank($this->input('keterangan'))) {
                    $validator->errors()->add('keterangan', 'Keterangan wajib diisi saat nominal tagihan diubah.');
                }
            },
        ];
    }
}
