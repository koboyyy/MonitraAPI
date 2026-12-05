<?php

namespace App\Http\Requests;

use App\Enums\KategoriKegiatan;
use App\Models\JenisKegiatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateJenisKegiatanRequest extends FormRequest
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
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'kategori' => ['sometimes', 'required', Rule::enum(KategoriKegiatan::class)],
            'hari' => ['sometimes', 'required', 'array', 'min:1'],
            'hari.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            'jam_mulai' => ['sometimes', 'required', 'date_format:H:i'],
            'jam_selesai' => ['sometimes', 'required', 'date_format:H:i'],
            'wajib' => ['sometimes', 'required', 'boolean'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'kode_sistem' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('jenis_kegiatan', 'kode_sistem')->ignore((int) $this->route('jenis_kegiatan'))],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->json()->all() === []) {
                    $validator->errors()->add('nama', 'Minimal satu field wajib diubah.');

                    return;
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $kind = JenisKegiatan::query()->find($this->route('jenis_kegiatan'));

                if ($kind === null) {
                    return;
                }

                $start = $this->input('jam_mulai', substr((string) $kind->jam_mulai, 0, 5));
                $end = $this->input('jam_selesai', substr((string) $kind->jam_selesai, 0, 5));

                if ($end <= $start) {
                    $validator->errors()->add('jam_selesai', 'Jam selesai harus setelah jam mulai.');
                }
            },
        ];
    }
}
