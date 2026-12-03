<?php

namespace App\Services\Laporan;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class LaporanFilterValidator
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{filter: array<string, mixed>, page: int, per_page: int, format: ?string}
     */
    public function validate(Laporan $laporan, array $input, User $user, bool $isExport = false): array
    {
        $rules = [
            'dari' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            ...$laporan->aturanFilter(),
        ];

        if ($isExport) {
            $rules['format'] = ['required', 'string', 'in:pdf,xlsx'];
        }

        $messages = [
            'dari.date_format' => 'Tanggal dari harus menggunakan format YYYY-MM-DD.',
            'sampai.date_format' => 'Tanggal sampai harus menggunakan format YYYY-MM-DD.',
            'per_tanggal.date_format' => 'Tanggal posisi harus menggunakan format YYYY-MM-DD.',
            'page.integer' => 'Halaman harus berupa angka.',
            'page.min' => 'Halaman minimal 1.',
            'per_page.integer' => 'Jumlah baris per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah baris per halaman minimal 1.',
            'per_page.max' => 'Jumlah baris per halaman maksimal 100.',
            'format.required' => 'Format ekspor wajib diisi (pdf atau xlsx).',
            'format.in' => 'Format ekspor harus pdf atau xlsx.',
            'santri_id.required' => 'Santri wajib dipilih untuk laporan ini.',
            'santri_id.integer' => 'ID santri harus berupa angka.',
        ];

        $validator = Validator::make($input, $rules, $messages);
        $validator->after(function ($validator) use ($input, $laporan): void {
            $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
            $maxDays = (int) config('pesantren.laporan.max_rentang_hari', 366);

            $rawDari = $input['dari'] ?? null;
            $rawSampai = $input['sampai'] ?? null;

            if (! $validator->errors()->has('dari') && ! $validator->errors()->has('sampai')) {
                [$dari, $sampai] = $this->resolveDates(
                    is_string($rawDari) && $rawDari !== '' ? $rawDari : null,
                    is_string($rawSampai) && $rawSampai !== '' ? $rawSampai : null,
                    $zona,
                );

                if ($sampai->lt($dari)) {
                    $validator->errors()->add('sampai', 'Tanggal sampai harus sama atau setelah tanggal dari.');
                } elseif (($dari->diffInDays($sampai) + 1) > $maxDays) {
                    $validator->errors()->add('sampai', "Rentang periode maksimal {$maxDays} hari.");
                }
            }

            if ($laporan instanceof ValidatesReportFilter) {
                $laporan->validateFilter($input, $validator);
            }
        });

        $validated = $validator->validate();
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
        [$dariCarbon, $sampaiCarbon] = $this->resolveDates(
            isset($validated['dari']) && $validated['dari'] !== '' ? (string) $validated['dari'] : null,
            isset($validated['sampai']) && $validated['sampai'] !== '' ? (string) $validated['sampai'] : null,
            $zona,
        );

        $validated['dari'] = $dariCarbon->toDateString();
        $validated['sampai'] = $sampaiCarbon->toDateString();

        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $format = isset($validated['format']) ? (string) $validated['format'] : null;

        unset($validated['page'], $validated['per_page'], $validated['format']);

        return [
            'filter' => $validated,
            'page' => $page,
            'per_page' => $perPage,
            'format' => $format,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{dari: string, sampai: string, format: string}
     */
    public function validateWaliRingkasan(array $input): array
    {
        $rules = [
            'dari' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'format' => ['sometimes', 'string', 'in:pdf,xlsx'],
        ];

        $validator = Validator::make($input, $rules, [
            'dari.date_format' => 'Tanggal dari harus menggunakan format YYYY-MM-DD.',
            'sampai.date_format' => 'Tanggal sampai harus menggunakan format YYYY-MM-DD.',
            'format.in' => 'Format ekspor harus pdf atau xlsx.',
        ]);

        $validator->after(function ($validator) use ($input): void {
            $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
            $maxDays = (int) config('pesantren.laporan.max_rentang_hari', 366);
            $rawDari = isset($input['dari']) && $input['dari'] !== '' ? (string) $input['dari'] : null;
            $rawSampai = isset($input['sampai']) && $input['sampai'] !== '' ? (string) $input['sampai'] : null;

            if (! $validator->errors()->has('dari') && ! $validator->errors()->has('sampai')) {
                [$dari, $sampai] = $this->resolveDates($rawDari, $rawSampai, $zona);

                if ($sampai->lt($dari)) {
                    $validator->errors()->add('sampai', 'Tanggal sampai harus sama atau setelah tanggal dari.');
                } elseif (($dari->diffInDays($sampai) + 1) > $maxDays) {
                    $validator->errors()->add('sampai', "Rentang periode maksimal {$maxDays} hari.");
                }
            }
        });

        $validated = $validator->validate();
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');
        [$dariCarbon, $sampaiCarbon] = $this->resolveDates(
            isset($validated['dari']) && $validated['dari'] !== '' ? (string) $validated['dari'] : null,
            isset($validated['sampai']) && $validated['sampai'] !== '' ? (string) $validated['sampai'] : null,
            $zona,
        );

        return [
            'dari' => $dariCarbon->toDateString(),
            'sampai' => $sampaiCarbon->toDateString(),
            'format' => (string) ($validated['format'] ?? 'pdf'),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveDates(?string $rawDari, ?string $rawSampai, string $zona): array
    {
        $now = Carbon::now($zona);

        if ($rawDari === null && $rawSampai === null) {
            return [$now->copy()->startOfMonth()->startOfDay(), $now->copy()->endOfMonth()->startOfDay()];
        }

        if ($rawDari !== null && $rawSampai === null) {
            $dari = Carbon::createFromFormat('Y-m-d', $rawDari, $zona)->startOfDay();

            return [$dari, $dari->copy()->endOfMonth()->startOfDay()];
        }

        if ($rawDari === null && $rawSampai !== null) {
            $sampai = Carbon::createFromFormat('Y-m-d', $rawSampai, $zona)->startOfDay();

            return [$sampai->copy()->startOfMonth()->startOfDay(), $sampai];
        }

        return [
            Carbon::createFromFormat('Y-m-d', (string) $rawDari, $zona)->startOfDay(),
            Carbon::createFromFormat('Y-m-d', (string) $rawSampai, $zona)->startOfDay(),
        ];
    }
}
