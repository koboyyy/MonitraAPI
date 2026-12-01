<?php

namespace App\Services;

use App\Enums\JenisKelamin;
use App\Exceptions\ConflictException;
use App\Imports\SantriRowsImport;
use App\Models\Asrama;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class SantriImportService
{
    private const MAX_ROWS = 1000;

    public function __construct(
        private SantriService $santriService,
        private WaliService $waliService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function import(
        UploadedFile $file,
        bool $preview,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): array {
        $rows = Excel::toCollection(new SantriRowsImport, $file)->first() ?? collect();
        $normalizedRows = $this->normalizeRows($rows);

        if (count($normalizedRows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => ['Jumlah baris data tidak boleh melebihi 1.000.'],
            ]);
        }

        if ($normalizedRows === []) {
            throw ValidationException::withMessages([
                'file' => ['Berkas tidak berisi baris data.'],
            ]);
        }

        $kelasIds = $this->resolveNames(
            Kelas::query(),
            collect($normalizedRows)->pluck('values.kelas')->filter()->unique()->values(),
        );
        $asramaIds = $this->resolveNames(
            Asrama::query(),
            collect($normalizedRows)->pluck('values.asrama')->filter()->unique()->values(),
        );
        $knownNis = $this->existingNis(collect($normalizedRows)->pluck('values.nis')->filter()->unique());
        $knownWalis = $this->existingWalis(collect($normalizedRows)->pluck('values.no_hp_wali')->filter()->unique());
        $seenNis = [];
        $validRows = [];
        $failedRows = [];

        foreach ($normalizedRows as $row) {
            $errors = $this->validateRow($row['values'], $kelasIds, $asramaIds, $knownNis, $seenNis, $knownWalis);

            if ($errors !== []) {
                $failedRows[] = [
                    'row' => $row['row'],
                    'reason' => implode('; ', array_unique($errors)),
                ];

                continue;
            }

            $seenNis[$row['values']['nis']] = true;
            $validRows[] = $row;
        }

        if ($preview) {
            return [
                'valid_count' => count($validRows),
                'valid' => array_map(fn (array $row): array => [
                    'row' => $row['row'],
                    'nis' => $row['values']['nis'],
                    'nama' => $row['values']['nama'],
                ], $validRows),
                'failed' => $failedRows,
            ];
        }

        $imported = 0;
        $createdWalis = [];

        foreach ($validRows as $row) {
            $values = $row['values'];
            $newWali = null;
            $createdWali = null;

            try {
                DB::transaction(function () use (
                    $values,
                    $kelasIds,
                    $asramaIds,
                    $knownWalis,
                    $actorId,
                    $ip,
                    $userAgent,
                    &$newWali,
                    &$createdWali,
                ): void {
                    $wali = $knownWalis[$values['no_hp_wali']][0] ?? null;

                    if ($wali === null) {
                        $created = $this->waliService->create([
                            'nama' => $values['nama_wali'],
                            'no_hp' => $values['no_hp_wali'],
                        ], $actorId, $ip, $userAgent, $values['nis']);
                        $wali = $created['wali'];
                        $createdWali = $wali;
                        $newWali = [
                            'wali_id' => $wali->id,
                            'username' => $wali->user->username,
                            'password_awal' => $created['password_awal'],
                        ];
                        $knownWalis[$values['no_hp_wali']] = [$wali];
                    }

                    $this->santriService->create([
                        'nis' => $values['nis'],
                        'nama' => $values['nama'],
                        'jenis_kelamin' => $values['jenis_kelamin'],
                        'tempat_lahir' => $values['tempat_lahir'],
                        'tgl_lahir' => $values['tgl_lahir'],
                        'alamat' => $values['alamat'],
                        'kelas_id' => $kelasIds[$values['kelas']],
                        'asrama_id' => $asramaIds[$values['asrama']],
                        'wali_id' => $wali->id,
                        'tgl_masuk' => $values['tgl_masuk'],
                    ], $actorId, $ip, $userAgent);
                });

                if ($newWali !== null) {
                    $newWali['row'] = $row['row'];
                    $createdWalis[] = $newWali;
                    $knownWalis[$values['no_hp_wali']] = [$createdWali];
                }

                $imported++;
            } catch (ConflictException $exception) {
                $failedRows[] = [
                    'row' => $row['row'],
                    'reason' => $exception->getMessage(),
                ];
            } catch (QueryException) {
                $failedRows[] = [
                    'row' => $row['row'],
                    'reason' => 'Gagal menyimpan baris karena data berubah atau bentrok.',
                ];
            }
        }

        return [
            'imported' => $imported,
            'failed' => $failedRows,
            'walis_created' => $createdWalis,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @return array<int, array{row: int, values: array<string, mixed>}>
     */
    private function normalizeRows(Collection $rows): array
    {
        $normalized = [];

        foreach ($rows as $offset => $row) {
            $values = $row instanceof Collection ? $row->toArray() : (array) $row;

            if (collect($values)->filter(fn (mixed $value): bool => $value !== null && $value !== '')->isEmpty()) {
                continue;
            }

            foreach ([
                'nis', 'nama', 'jenis_kelamin', 'tempat_lahir', 'alamat', 'kelas', 'asrama', 'nama_wali', 'no_hp_wali',
            ] as $field) {
                $value = $values[$field] ?? null;
                $values[$field] = is_scalar($value) ? trim((string) $value) : null;
            }

            foreach (['tgl_lahir', 'tgl_masuk'] as $dateField) {
                $values[$dateField] = $this->normalizeDate($values[$dateField] ?? null);
            }

            $normalized[] = [
                'row' => ((int) $offset) + 2,
                'values' => $values,
            ];
        }

        return $normalized;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_numeric($value) && (float) $value >= 1 && (float) $value <= 100000) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        return is_scalar($value) ? trim((string) $value) : null;
    }

    /**
     * @param  Builder<Kelas|Asrama>  $query
     * @param  Collection<int, string>  $names
     * @return array<string, int>
     */
    private function resolveNames(Builder $query, Collection $names): array
    {
        $resolved = [];

        foreach ($names->chunk(500) as $chunk) {
            $resolved += (clone $query)->whereIn('nama', $chunk)->pluck('id', 'nama')->all();
        }

        return $resolved;
    }

    /**
     * @param  Collection<int, string>  $nisValues
     * @return array<string, true>
     */
    private function existingNis(Collection $nisValues): array
    {
        $existing = [];

        foreach ($nisValues->chunk(500) as $chunk) {
            foreach (Santri::query()->whereIn('nis', $chunk)->pluck('nis') as $nis) {
                $existing[$nis] = true;
            }
        }

        return $existing;
    }

    /**
     * @param  Collection<int, string>  $phoneNumbers
     * @return array<string, array<int, Wali>>
     */
    private function existingWalis(Collection $phoneNumbers): array
    {
        $walis = [];

        foreach ($phoneNumbers->chunk(500) as $chunk) {
            foreach ($this->waliService->listByPhoneNumbers($chunk->all()) as $wali) {
                $walis[$wali->no_hp][] = $wali;
            }
        }

        return $walis;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, int>  $kelasIds
     * @param  array<string, int>  $asramaIds
     * @param  array<string, true>  $knownNis
     * @param  array<string, true>  $seenNis
     * @param  array<string, array<int, Wali>>  $knownWalis
     * @return array<int, string>
     */
    private function validateRow(
        array $values,
        array $kelasIds,
        array $asramaIds,
        array $knownNis,
        array $seenNis,
        array $knownWalis,
    ): array {
        $validator = Validator::make($values, [
            'nis' => ['required', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:255'],
            'jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['nullable', 'string', 'max:255'],
            'tgl_lahir' => ['nullable', 'date'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'kelas' => ['required', 'string', 'max:255'],
            'asrama' => ['required', 'string', 'max:255'],
            'nama_wali' => ['required', 'string', 'max:255'],
            'no_hp_wali' => ['required', 'string', 'regex:/^(?:08\d{8,11}|\+628\d{8,11})$/'],
            'tgl_masuk' => ['required', 'date'],
        ]);
        $errors = $validator->errors()->all();

        if ($validator->errors()->isEmpty()) {
            if (isset($knownNis[$values['nis']]) || isset($seenNis[$values['nis']])) {
                $errors[] = 'NIS sudah terdaftar atau duplikat dalam berkas.';
            }

            if (! isset($kelasIds[$values['kelas']])) {
                $errors[] = 'Kelas tidak ditemukan.';
            }

            if (! isset($asramaIds[$values['asrama']])) {
                $errors[] = 'Asrama tidak ditemukan.';
            }

            if (count($knownWalis[$values['no_hp_wali']] ?? []) > 1) {
                $errors[] = 'Nomor HP terdaftar pada lebih dari satu wali.';
            }
        }

        return $errors;
    }
}
