<?php

return [
    'nama_pondok' => env('PONDOK_NAME', 'Pondok Pesantren'),
    'alamat' => env('PONDOK_ADDRESS', 'Alamat Pondok Pesantren'),
    'logo_path' => env('PONDOK_LOGO_PATH'),
    'tahun_ajaran_mulai_bulan' => 7,
    'tahun_ajaran_tanggal_mulai' => 1,
    'dashboard' => [
        'jatuh_tempo_hari' => 7,
        'alpa_berulang_min' => 3,
        'alpa_berulang_hari' => 14,
        'top_list' => 5,
    ],
    'laporan' => [
        'max_rentang_hari' => 366,
        'max_baris_pdf' => 500,
        'max_baris_xlsx' => 20000,
        'zona' => 'Asia/Jakarta',
    ],
    'rapor' => [
        'hari' => 5,
        'jam' => '16:00',
        'pesan_pembuka' => 'Semoga rapor ini menjadi bekal untuk tumbuh lebih baik setiap minggu.',
        'siapkan_jam_sebelum' => 24,
    ],
];
