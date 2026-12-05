<?php

namespace App\Services;

class Redactor
{
    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public function sanitizeArray(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $safe = [];

        foreach ($values as $key => $value) {
            if (mb_strtolower((string) $key) === 'must_change_password') {
                $safe['wajib_ganti_kata_sandi'] = '[disembunyikan]';

                continue;
            }

            if ($this->isSensitiveKey((string) $key)) {
                $safe[$key] = '[disembunyikan]';
            } elseif (is_array($value)) {
                $safe[$key] = $this->sanitizeArray($value);
            } else {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    public function sanitizeScalar(mixed $value): mixed
    {
        return $value;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = mb_strtolower($key);

        return str_contains($normalized, 'password')
            || str_contains($normalized, 'password_awal')
            || str_contains($normalized, 'token')
            || str_contains($normalized, 'authorization')
            || str_contains($normalized, 'secret')
            || str_contains($normalized, 'key');
    }
}
