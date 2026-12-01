<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SantriTemplateExport implements FromArray, WithHeadings
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'nis',
            'nama',
            'jenis_kelamin',
            'tempat_lahir',
            'tgl_lahir',
            'alamat',
            'kelas',
            'asrama',
            'nama_wali',
            'no_hp_wali',
            'tgl_masuk',
        ];
    }
}
