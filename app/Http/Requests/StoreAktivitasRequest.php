<?php

namespace App\Http\Requests;

use App\Enums\KategoriKegiatan;
use App\Models\JenisKegiatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAktivitasRequest extends FormRequest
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
            'jenis_kegiatan_id' => ['required', 'integer', 'exists:jenis_kegiatan,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'ringkasan' => ['required', 'string', 'max:2000'],
            'detail' => ['sometimes', 'array:surah,ayat_awal,ayat_akhir,nilai'],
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
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $kind = JenisKegiatan::query()->find($this->integer('jenis_kegiatan_id'));

                if ($kind === null) {
                    return;
                }

                if (! $kind->is_active) {
                    $validator->errors()->add('jenis_kegiatan_id', 'Jenis kegiatan tidak aktif.');
                }

                $hasDetail = $this->exists('detail');
                $isTahfidz = $kind->kategori === KategoriKegiatan::Tahfidz;

                if ($isTahfidz && ! $hasDetail) {
                    $validator->errors()->add('detail', 'Detail wajib diisi untuk kegiatan tahfidz.');
                } elseif (! $isTahfidz && $hasDetail) {
                    $validator->errors()->add('detail', 'Detail hanya berlaku untuk kegiatan tahfidz.');
                }
            },
        ];
    }
}
