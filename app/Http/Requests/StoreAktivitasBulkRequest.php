<?php

namespace App\Http\Requests;

use App\Enums\KategoriKegiatan;
use App\Models\JenisKegiatan;
use App\Models\User;
use App\Services\SantriAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAktivitasBulkRequest extends FormRequest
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
            'jenis_kegiatan_id' => ['required', 'integer', 'exists:jenis_kegiatan,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:santri_id,ringkasan,detail'],
            'items.*.santri_id' => ['required', 'integer', 'exists:santris,id'],
            'items.*.ringkasan' => ['required', 'string', 'max:2000'],
            'items.*.detail' => ['sometimes', 'array:surah,ayat_awal,ayat_akhir,nilai'],
            'items.*.detail.surah' => ['required_with:items.*.detail', 'integer', 'between:1,114'],
            'items.*.detail.ayat_awal' => ['required_with:items.*.detail', 'integer', 'min:1'],
            'items.*.detail.ayat_akhir' => ['required_with:items.*.detail', 'integer', 'gte:items.*.detail.ayat_awal'],
            'items.*.detail.nilai' => ['sometimes', 'integer', 'between:0,100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('items')) {
                    return;
                }

                $kind = JenisKegiatan::query()->find($this->integer('jenis_kegiatan_id'));

                if ($kind === null || $validator->errors()->has('jenis_kegiatan_id')) {
                    return;
                }

                if (! $kind->is_active) {
                    $validator->errors()->add('jenis_kegiatan_id', 'Jenis kegiatan tidak aktif.');
                }

                $isTahfidz = $kind->kategori === KategoriKegiatan::Tahfidz;
                $items = $this->input('items', []);

                if (! is_array($items)) {
                    return;
                }

                $santriIds = collect($items)->pluck('santri_id')->filter()->unique()->all();
                $user = $this->user();

                if (! $user instanceof User) {
                    return;
                }

                $allowedIds = app(SantriAccessService::class)->santriScope($user)
                    ->whereIn('id', $santriIds)
                    ->pluck('id')
                    ->map(fn (int|string $id): int => (int) $id)
                    ->all();

                foreach ($items as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    if (isset($item['santri_id'])
                        && ! in_array((int) $item['santri_id'], $allowedIds, true)
                        && ! $validator->errors()->has("items.{$index}.santri_id")) {
                        $validator->errors()->add("items.{$index}.santri_id", 'Santri berada di luar cakupan ustadz.');
                    }

                    $hasDetail = array_key_exists('detail', $item);

                    if ($isTahfidz && ! $hasDetail) {
                        $validator->errors()->add("items.{$index}.detail", 'Detail wajib diisi untuk kegiatan tahfidz.');
                    } elseif (! $isTahfidz && $hasDetail) {
                        $validator->errors()->add("items.{$index}.detail", 'Detail hanya berlaku untuk kegiatan tahfidz.');
                    }
                }
            },
        ];
    }
}
