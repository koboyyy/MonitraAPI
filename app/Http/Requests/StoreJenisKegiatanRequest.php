<?php

namespace App\Http\Requests;

use App\Enums\KategoriKegiatan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJenisKegiatanRequest extends FormRequest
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
            'nama' => ['required', 'string', 'max:255'],
            'kategori' => ['required', Rule::enum(KategoriKegiatan::class)],
            'hari' => ['required', 'array', 'min:1'],
            'hari.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'wajib' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'kode_sistem' => ['sometimes', 'nullable', 'string', 'max:100', 'unique:jenis_kegiatan,kode_sistem'],
        ];
    }
}
