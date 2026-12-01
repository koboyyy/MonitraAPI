<?php

namespace App\Http\Requests;

use App\Enums\MetodePembayaran;
use Illuminate\Foundation\Http\FormRequest;

class StorePembayaranRequest extends FormRequest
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
            'tgl_bayar' => ['required', 'date_format:Y-m-d'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'metode' => ['required', 'string', 'in:'.implode(',', array_map(
                fn (MetodePembayaran $metode): string => $metode->value,
                MetodePembayaran::cases(),
            ))],
            'bukti' => ['sometimes', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'extensions:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }
}
