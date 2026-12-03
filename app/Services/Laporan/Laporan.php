<?php

namespace App\Services\Laporan;

use App\Enums\Role;
use App\Models\User;

interface Laporan
{
    public function kode(): string;

    public function judul(): string;

    /**
     * @return list<Role>
     */
    public function peranDiizinkan(): array;

    /**
     * @return array<string, mixed>
     */
    public function aturanFilter(): array;

    /**
     * @return list<string>
     */
    public function parameterDidukung(): array;

    /**
     * @param  array<string, mixed>  $filter
     * @return list<array{key: string, label: string, tipe: string}>
     */
    public function kolom(array $filter = []): array;

    /**
     * @param  array<string, mixed>  $filter
     * @return iterable<int, array<string, mixed>>
     */
    public function baris(array $filter, User $user): iterable;

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function total(array $filter, User $user): array;
}
