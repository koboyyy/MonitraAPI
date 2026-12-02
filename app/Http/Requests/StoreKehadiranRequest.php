<?php

namespace App\Http\Requests;

use App\Enums\StatusKehadiran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreKehadiranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santris,id'],
            'jenis_kegiatan_id' => ['required', 'integer', 'exists:jenis_kegiatan,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(StatusKehadiran::class)],
            'menit_terlambat' => ['sometimes', 'integer', 'min:0'],
            'catatan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('status') !== 'terlambat') {
                    return;
                }

                if (! is_numeric($this->input('menit_terlambat')) || (int) $this->input('menit_terlambat') <= 0) {
                    $validator->errors()->add(
                        'menit_terlambat',
                        'Menit terlambat wajib lebih dari 0 untuk status terlambat.',
                    );
                }
            },
        ];
    }
}
