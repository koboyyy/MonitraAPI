<?php

namespace App\Http\Requests;

use App\Enums\StatusKehadiran;
use App\Models\User;
use App\Services\SantriAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreKehadiranBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis_kegiatan_id' => ['required', 'integer', 'exists:jenis_kegiatan,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:santri_id,status,menit_terlambat,catatan'],
            'items.*.santri_id' => ['required', 'integer', 'exists:santris,id'],
            'items.*.status' => ['required', Rule::enum(StatusKehadiran::class)],
            'items.*.menit_terlambat' => ['sometimes', 'integer', 'min:0'],
            'items.*.catatan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['jenis_kegiatan_id', 'tanggal', 'items'])
                    || ! is_array($this->input('items'))) {
                    return;
                }

                if ($this->input('tanggal') > now()->toDateString()) {
                    $validator->errors()->add('tanggal', 'Tanggal kehadiran tidak boleh di masa depan.');
                }

                $user = $this->user();
                $items = $this->input('items');
                $santriIds = collect($items)
                    ->filter(fn (mixed $item): bool => is_array($item) && is_numeric($item['santri_id'] ?? null))
                    ->pluck('santri_id')
                    ->map(fn (int|string $id): int => (int) $id)
                    ->unique()
                    ->all();
                $allowedIds = $user instanceof User
                    ? app(SantriAccessService::class)->santriScope($user)
                        ->whereIn('id', $santriIds)
                        ->pluck('id')
                        ->map(fn (int|string $id): int => (int) $id)
                        ->all()
                    : [];

                foreach ($items as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    if (is_numeric($item['santri_id'] ?? null)
                        && ! in_array((int) $item['santri_id'], $allowedIds, true)
                        && ! $validator->errors()->has("items.{$index}.santri_id")) {
                        $validator->errors()->add(
                            "items.{$index}.santri_id",
                            'Santri berada di luar cakupan ustadz.',
                        );
                    }

                    if (($item['status'] ?? null) === 'terlambat'
                        && (! is_numeric($item['menit_terlambat'] ?? null) || (int) $item['menit_terlambat'] <= 0)
                        && ! $validator->errors()->has("items.{$index}.menit_terlambat")) {
                        $validator->errors()->add(
                            "items.{$index}.menit_terlambat",
                            'Menit terlambat wajib lebih dari 0 untuk status terlambat.',
                        );
                    }
                }
            },
        ];
    }
}
