<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SystemSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bobot_skor' => ['required', 'array:ibadah,kehadiran_harian,tahfidz,disiplin'],
            'bobot_skor.ibadah' => ['required', 'integer', 'between:5,60'],
            'bobot_skor.kehadiran_harian' => ['required', 'integer', 'between:5,60'],
            'bobot_skor.tahfidz' => ['required', 'integer', 'between:5,60'],
            'bobot_skor.disiplin' => ['required', 'integer', 'between:5,60'],
            'peringatan_dini' => ['required', 'array:alpa_berturut_turut,poin_pelanggaran,penurunan_skor_dua_minggu,keterlambatan_tagihan'],
            'peringatan_dini.alpa_berturut_turut' => ['required', 'integer', 'min:1'],
            'peringatan_dini.poin_pelanggaran' => ['required', 'integer', 'min:1'],
            'peringatan_dini.penurunan_skor_dua_minggu' => ['required', 'integer', 'min:1'],
            'peringatan_dini.keterlambatan_tagihan' => ['required', 'integer', 'min:1'],
            'jadwal_rapor' => ['required', 'array:hari,jam,pesan_pembuka,siapkan_jam_sebelum'],
            'jadwal_rapor.hari' => ['required', 'integer', 'between:1,7'],
            'jadwal_rapor.jam' => ['required', 'date_format:H:i'],
            'jadwal_rapor.pesan_pembuka' => ['required', 'string', 'max:200'],
            'jadwal_rapor.siapkan_jam_sebelum' => ['required', 'integer', 'between:1,72'],
            'keuangan' => ['required', 'array:termin_cicilan_maksimal,pembulatan_infak'],
            'keuangan.termin_cicilan_maksimal' => ['required', 'integer', 'in:2,3'],
            'keuangan.pembulatan_infak' => ['required', 'integer', 'in:1000,5000,10000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (array_sum($this->input('bobot_skor')) !== 100) {
                    $validator->errors()->add('bobot_skor', 'Total bobot skor karakter harus tepat 100%.');
                }
            },
        ];
    }
}
