<?php

namespace App\Services\Laporan;

use Illuminate\Validation\Validator;

interface ValidatesReportFilter
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function validateFilter(array $input, Validator $validator): void;
}
