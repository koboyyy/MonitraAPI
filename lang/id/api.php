<?php

return [
    'auth' => [
        'failed' => 'Username atau password salah',
        'logged_out' => 'Berhasil keluar.',
        'password_changed' => 'Kata sandi berhasil diubah.',
        'password_change_required' => 'Anda harus mengubah kata sandi sebelum melanjutkan.',
        'registration_nis_invalid' => 'Data pendaftaran tidak dapat diverifikasi.',
    ],
    'errors' => [
        'bad_request' => 'Permintaan tidak valid.',
        'unauthenticated' => 'Tidak terautentikasi.',
        'forbidden' => 'Akses ditolak.',
        'not_found' => 'Data tidak ditemukan.',
        'conflict' => 'Terjadi konflik data.',
        'validation' => 'Data yang dikirim tidak valid.',
        'rate_limited' => 'Terlalu banyak permintaan. Silakan coba kembali nanti.',
        'internal' => 'Terjadi kesalahan internal.',
    ],
    'users' => [
        'cannot_disable_self' => 'Admin tidak dapat menonaktifkan akunnya sendiri.',
    ],
    'data_induk' => [
        'kelas_has_santri' => 'Kelas tidak dapat dihapus selama masih memiliki santri atau ustadz binaan.',
        'asrama_has_santri' => 'Asrama tidak dapat dihapus selama masih memiliki santri atau musyrif.',
        'wali_has_santri' => 'Wali tidak dapat dihapus karena masih memiliki santri.',
        'ustadz_has_assignments' => 'Ustadz tidak dapat dihapus selama masih memiliki penugasan.',
        'wali_username_conflict' => 'Nomor HP dan NIS tidak dapat digunakan sebagai username wali.',
        'ustadz_username_conflict' => 'Nomor HP sudah digunakan sebagai username akun lain.',
        'duplicate_wali_phone' => 'Nomor HP terhubung ke lebih dari satu wali.',
        'deleted' => 'Data berhasil dihapus.',
    ],
];
