<?php

namespace App\Http\Requests;

use App\Enums\TipeUangSaku;
use Illuminate\Foundation\Http\FormRequest;

class WaliUangSakuIndexRequest extends FormRequest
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
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'dari' => ['sometimes', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'tipe' => ['sometimes', 'string', 'in:'.implode(',', array_map(
                fn (TipeUangSaku $tipe): string => $tipe->value,
                TipeUangSaku::cases(),
            ))],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dari.date_format' => 'Tanggal awal harus menggunakan format YYYY-MM-DD.',
            'sampai.date_format' => 'Tanggal akhir harus menggunakan format YYYY-MM-DD.',
            'sampai.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            'tipe.in' => 'Tipe transaksi harus setor atau tarik.',
            'page.integer' => 'Halaman harus berupa angka.',
            'page.min' => 'Halaman minimal 1.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
