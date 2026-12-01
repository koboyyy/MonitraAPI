<?php

namespace App\Http\Requests;

use App\Enums\TipeUangSaku;
use Illuminate\Foundation\Http\FormRequest;

class StoreUangSakuRequest extends FormRequest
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
            'santri_id' => ['required', 'integer', 'exists:santris,id'],
            'tipe' => ['required', 'string', 'in:'.implode(',', array_map(
                fn (TipeUangSaku $tipe): string => $tipe->value,
                TipeUangSaku::cases(),
            ))],
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'santri_id.required' => 'Santri wajib dipilih.',
            'santri_id.integer' => 'ID santri harus berupa angka.',
            'santri_id.exists' => 'Santri tidak ditemukan.',
            'tipe.required' => 'Tipe transaksi wajib dipilih.',
            'tipe.in' => 'Tipe transaksi harus setor atau tarik.',
            'jumlah.required' => 'Jumlah wajib diisi.',
            'jumlah.integer' => 'Jumlah harus berupa bilangan bulat rupiah.',
            'jumlah.min' => 'Jumlah harus lebih dari nol.',
            'tanggal.required' => 'Tanggal transaksi wajib diisi.',
            'tanggal.date_format' => 'Tanggal transaksi harus menggunakan format YYYY-MM-DD.',
            'keterangan.string' => 'Keterangan harus berupa teks.',
            'keterangan.max' => 'Keterangan maksimal 2000 karakter.',
        ];
    }
}
