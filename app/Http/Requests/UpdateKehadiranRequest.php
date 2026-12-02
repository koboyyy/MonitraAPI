<?php

namespace App\Http\Requests;

use App\Enums\StatusKehadiran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateKehadiranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', Rule::enum(StatusKehadiran::class)],
            'menit_terlambat' => ['sometimes', 'integer', 'min:0'],
            'catatan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! $this->exists('status') && ! $this->exists('menit_terlambat') && ! $this->exists('catatan')) {
                    $validator->errors()->add('kehadiran', 'Minimal satu data koreksi wajib diisi.');

                    return;
                }

                if ($this->input('status') === 'terlambat'
                    && (! is_numeric($this->input('menit_terlambat')) || (int) $this->input('menit_terlambat') <= 0)) {
                    $validator->errors()->add(
                        'menit_terlambat',
                        'Menit terlambat wajib lebih dari 0 untuk status terlambat.',
                    );
                }
            },
        ];
    }
}
