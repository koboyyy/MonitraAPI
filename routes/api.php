<?php

use App\Http\Controllers\Api\V1\AktivitasController;
use App\Http\Controllers\Api\V1\AmbangPoinController;
use App\Http\Controllers\Api\V1\AsramaController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\DisiplinController;
use App\Http\Controllers\Api\V1\JenisKegiatanController;
use App\Http\Controllers\Api\V1\JenisPelanggaranController;
use App\Http\Controllers\Api\V1\JenisTagihanController;
use App\Http\Controllers\Api\V1\KehadiranController;
use App\Http\Controllers\Api\V1\KelasController;
use App\Http\Controllers\Api\V1\LaporanController;
use App\Http\Controllers\Api\V1\NotifikasiController;
use App\Http\Controllers\Api\V1\PelanggaranController;
use App\Http\Controllers\Api\V1\PembayaranController;
use App\Http\Controllers\Api\V1\PembinaanController;
use App\Http\Controllers\Api\V1\PerizinanController;
use App\Http\Controllers\Api\V1\RaporMingguanController;
use App\Http\Controllers\Api\V1\SantriController;
use App\Http\Controllers\Api\V1\SistemController;
use App\Http\Controllers\Api\V1\StreakController;
use App\Http\Controllers\Api\V1\SystemSettingsController;
use App\Http\Controllers\Api\V1\TagihanController;
use App\Http\Controllers\Api\V1\TunggakanController;
use App\Http\Controllers\Api\V1\UangSakuController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UstadzController;
use App\Http\Controllers\Api\V1\WaliController;
use App\Http\Controllers\Api\V1\WaliDisiplinController;
use App\Http\Controllers\Api\V1\WaliKeuanganController;
use App\Http\Controllers\Api\V1\WaliPerizinanController;
use App\Http\Controllers\Api\V1\WaliUangSakuController;
use App\Http\Middleware\EnsureLocalWaliRegistration;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/register/wali', [AuthController::class, 'registerWali'])
    ->middleware(['throttle:login', EnsureLocalWaliRegistration::class]);

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])
        ->middleware(['token:refresh', 'password.changed']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])
        ->middleware('token:access');
    Route::get('/auth/me', [AuthController::class, 'me'])
        ->middleware(['token:access', 'password.changed']);
    Route::put('/auth/password', [AuthController::class, 'changePassword'])
        ->middleware(['token:access', 'throttle:password']);

    Route::middleware(['token:access', 'password.changed'])->group(function (): void {
        Route::get('/audit-log', [AuditLogController::class, 'index'])
            ->middleware('role:admin,pimpinan');
        Route::get('/sistem/status-backup', [SistemController::class, 'statusBackup'])
            ->middleware('role:admin,pimpinan');

        Route::get('/dashboard', [DashboardController::class, 'show'])
            ->middleware('role:admin,pimpinan,kepala_pengasuhan,bendahara,ustadz');

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,bendahara,ustadz')->group(function (): void {
            Route::get('/laporan', [LaporanController::class, 'index']);
            Route::get('/laporan/{kode}', [LaporanController::class, 'show']);
            Route::get('/laporan/{kode}/export', [LaporanController::class, 'export'])
                ->middleware('throttle:export');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,bendahara,ustadz')->group(function (): void {
            Route::get('/jenis-kegiatan', [JenisKegiatanController::class, 'index']);
            Route::get('/jenis-kegiatan/{jenis_kegiatan}', [JenisKegiatanController::class, 'show'])
                ->whereNumber('jenis_kegiatan');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/jenis-kegiatan', [JenisKegiatanController::class, 'store']);
            Route::put('/jenis-kegiatan/{jenis_kegiatan}', [JenisKegiatanController::class, 'update'])
                ->whereNumber('jenis_kegiatan');
            Route::delete('/jenis-kegiatan/{jenis_kegiatan}', [JenisKegiatanController::class, 'destroy'])
                ->whereNumber('jenis_kegiatan');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::get('/kehadiran', [KehadiranController::class, 'index']);
            Route::get('/kehadiran/rekap', [KehadiranController::class, 'rekap']);
            Route::get('/kehadiran/form', [KehadiranController::class, 'form'])
                ->middleware('role:admin,kepala_pengasuhan,ustadz');
            Route::get('/kehadiran/{kehadiran}', [KehadiranController::class, 'show'])
                ->whereNumber('kehadiran');

            Route::get('/aktivitas', [AktivitasController::class, 'index']);
            Route::get('/aktivitas/{aktivitas}', [AktivitasController::class, 'show'])
                ->whereNumber('aktivitas');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::get('/perizinan', [PerizinanController::class, 'index']);
            Route::get('/perizinan/aktif', [PerizinanController::class, 'active']);
            Route::get('/perizinan/{perizinan}', [PerizinanController::class, 'show'])
                ->whereNumber('perizinan');
            Route::get('/perizinan/{perizinan}/lampiran', [PerizinanController::class, 'lampiran'])
                ->whereNumber('perizinan');
        });

        Route::middleware('role:admin,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::post('/perizinan', [PerizinanController::class, 'store'])
                ->middleware('idempotent');
            Route::put('/perizinan/{perizinan}', [PerizinanController::class, 'update'])
                ->whereNumber('perizinan');
            Route::post('/perizinan/{perizinan}/berangkat', [PerizinanController::class, 'depart'])
                ->whereNumber('perizinan');
            Route::post('/perizinan/{perizinan}/kembali', [PerizinanController::class, 'kembali'])
                ->whereNumber('perizinan');
            Route::post('/perizinan/{perizinan}/batal', [PerizinanController::class, 'cancel'])
                ->whereNumber('perizinan');
            Route::post('/perizinan/{perizinan}/batalkan', [PerizinanController::class, 'batalkan'])
                ->whereNumber('perizinan');
        });

        Route::middleware('role:kepala_pengasuhan,ustadz')->group(function (): void {
            Route::post('/perizinan/{perizinan}/setujui', [PerizinanController::class, 'approve'])
                ->whereNumber('perizinan');
            Route::post('/perizinan/{perizinan}/tolak', [PerizinanController::class, 'reject'])
                ->whereNumber('perizinan');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::get('/jenis-pelanggaran', [JenisPelanggaranController::class, 'index']);
            Route::get('/jenis-pelanggaran/{jenis_pelanggaran}', [JenisPelanggaranController::class, 'show'])
                ->whereNumber('jenis_pelanggaran');

            Route::get('/pelanggaran', [PelanggaranController::class, 'index']);
            Route::get('/pelanggaran/{pelanggaran}', [PelanggaranController::class, 'show'])
                ->whereNumber('pelanggaran');

            Route::get('/pembinaan', [PembinaanController::class, 'index']);
            Route::get('/pembinaan/{pembinaan}', [PembinaanController::class, 'show'])
                ->whereNumber('pembinaan');

            Route::get('/santri/{santri}/poin', [DisiplinController::class, 'santriPoin'])
                ->whereNumber('santri');
            Route::get('/santri/{santri}/riwayat-disiplin', [DisiplinController::class, 'riwayatDisiplin'])
                ->whereNumber('santri');
            Route::get('/disiplin/perlu-pembinaan', [DisiplinController::class, 'perluPembinaan']);
        });

        Route::middleware('role:ustadz,kepala_pengasuhan')->group(function (): void {
            Route::post('/pelanggaran', [PelanggaranController::class, 'store']);
            Route::post('/pembinaan', [PembinaanController::class, 'store']);
        });

        Route::middleware('role:kepala_pengasuhan')->group(function (): void {
            Route::post('/santri/{santri}/peringatan/tutup', [DisiplinController::class, 'tutupPeringatan'])
                ->whereNumber('santri');
            Route::post('/jenis-pelanggaran', [JenisPelanggaranController::class, 'store']);
            Route::put('/jenis-pelanggaran/{jenis_pelanggaran}', [JenisPelanggaranController::class, 'update'])
                ->whereNumber('jenis_pelanggaran');
            Route::delete('/jenis-pelanggaran/{jenis_pelanggaran}', [JenisPelanggaranController::class, 'destroy'])
                ->whereNumber('jenis_pelanggaran');

            Route::put('/pelanggaran/{pelanggaran}', [PelanggaranController::class, 'update'])
                ->whereNumber('pelanggaran');
            Route::delete('/pelanggaran/{pelanggaran}', [PelanggaranController::class, 'destroy'])
                ->whereNumber('pelanggaran');

            Route::put('/pembinaan/{pembinaan}', [PembinaanController::class, 'update'])
                ->whereNumber('pembinaan');
            Route::delete('/pembinaan/{pembinaan}', [PembinaanController::class, 'destroy'])
                ->whereNumber('pembinaan');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan')->group(function (): void {
            Route::get('/ambang-poin', [AmbangPoinController::class, 'index']);
            Route::get('/ambang-poin/{ambang_poin}', [AmbangPoinController::class, 'show'])
                ->whereNumber('ambang_poin');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/ambang-poin', [AmbangPoinController::class, 'store']);
            Route::put('/ambang-poin/{ambang_poin}', [AmbangPoinController::class, 'update'])
                ->whereNumber('ambang_poin');
            Route::delete('/ambang-poin/{ambang_poin}', [AmbangPoinController::class, 'destroy'])
                ->whereNumber('ambang_poin');
        });

        Route::middleware('role:admin,ustadz')->group(function (): void {
            Route::post('/aktivitas', [AktivitasController::class, 'store']);
            Route::post('/aktivitas/bulk', [AktivitasController::class, 'bulk']);
        });

        Route::middleware('role:ustadz,kepala_pengasuhan')->group(function (): void {
            Route::post('/kehadiran', [KehadiranController::class, 'store']);
            Route::post('/kehadiran/bulk', [KehadiranController::class, 'bulk']);
            Route::put('/kehadiran/{kehadiran}', [KehadiranController::class, 'update'])
                ->whereNumber('kehadiran');
        });

        Route::middleware('role:admin,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::put('/aktivitas/{aktivitas}', [AktivitasController::class, 'update'])
                ->whereNumber('aktivitas');
        });

        Route::delete('/aktivitas/{aktivitas}', [AktivitasController::class, 'destroy'])
            ->whereNumber('aktivitas')
            ->middleware('role:admin');

        Route::middleware('role:bendahara,admin,pimpinan')->group(function (): void {
            Route::get('/uang-saku', [UangSakuController::class, 'index']);
            Route::get('/uang-saku/saldo', [UangSakuController::class, 'saldo']);
        });

        Route::middleware('role:bendahara')->group(function (): void {
            Route::post('/uang-saku', [UangSakuController::class, 'store'])
                ->middleware('idempotent');
            Route::patch('/uang-saku/{uang_saku}', [UangSakuController::class, 'update'])
                ->whereNumber('uang_saku');
            Route::post('/uang-saku/{uang_saku}/void', [UangSakuController::class, 'void'])
                ->whereNumber('uang_saku');
        });

        Route::middleware('role:bendahara,admin,pimpinan')->group(function (): void {
            Route::get('/jenis-tagihan', [JenisTagihanController::class, 'index']);
            Route::get('/jenis-tagihan/{jenis_tagihan}', [JenisTagihanController::class, 'show'])
                ->whereNumber('jenis_tagihan');

            Route::get('/tagihan', [TagihanController::class, 'index']);
            Route::get('/tagihan/{tagihan}', [TagihanController::class, 'show'])->whereNumber('tagihan');
            Route::get('/pembayaran/{pembayaran}', [PembayaranController::class, 'show'])
                ->whereNumber('pembayaran');
            Route::get('/pembayaran/{pembayaran}/kuitansi', [PembayaranController::class, 'kuitansi'])
                ->whereNumber('pembayaran');
            Route::get('/pembayaran/{pembayaran}/bukti', [PembayaranController::class, 'bukti'])
                ->whereNumber('pembayaran');
            Route::get('/tunggakan', [TunggakanController::class, 'index']);
        });

        Route::middleware('role:bendahara')->group(function (): void {
            Route::post('/jenis-tagihan', [JenisTagihanController::class, 'store']);
            Route::put('/jenis-tagihan/{jenis_tagihan}', [JenisTagihanController::class, 'update'])
                ->whereNumber('jenis_tagihan');
            Route::delete('/jenis-tagihan/{jenis_tagihan}', [JenisTagihanController::class, 'destroy'])
                ->whereNumber('jenis_tagihan');

            Route::post('/tagihan', [TagihanController::class, 'store']);
            Route::post('/tagihan/massal', [TagihanController::class, 'massal']);
            Route::put('/tagihan/{tagihan}', [TagihanController::class, 'update'])->whereNumber('tagihan');
            Route::post('/tagihan/{tagihan}/batal', [TagihanController::class, 'batal'])
                ->whereNumber('tagihan');
            Route::post('/tagihan/{tagihan}/pembayaran', [PembayaranController::class, 'store'])
                ->whereNumber('tagihan')
                ->middleware('idempotent');
            Route::post('/pembayaran/{pembayaran}/void', [PembayaranController::class, 'void'])
                ->whereNumber('pembayaran');
        });

        Route::get('/users', [UserController::class, 'index'])->middleware('role:admin,pimpinan');
        Route::get('/users/{user}', [UserController::class, 'show'])
            ->whereNumber('user')
            ->middleware('role:admin,pimpinan');

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/users', [UserController::class, 'store']);
            Route::put('/users/{user}', [UserController::class, 'update'])->whereNumber('user');
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
                ->whereNumber('user')
                ->middleware('throttle:password');
            Route::patch('/users/{user}/status', [UserController::class, 'setStatus'])
                ->whereNumber('user');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,bendahara,ustadz')->group(function (): void {
            Route::get('/santri/import/template', [SantriController::class, 'template'])
                ->middleware('role:admin');
            Route::post('/santri/import', [SantriController::class, 'import'])
                ->middleware(['role:admin', 'throttle:upload']);
            Route::get('/santri', [SantriController::class, 'index']);
            Route::get('/santri/{santri}/ringkasan', [SantriController::class, 'summary'])->whereNumber('santri');
            Route::get('/santri/{santri}', [SantriController::class, 'show'])->whereNumber('santri');

            Route::get('/wali', [WaliController::class, 'index']);
            Route::get('/wali/{wali}', [WaliController::class, 'show'])->whereNumber('wali');
            Route::get('/ustadz', [UstadzController::class, 'index']);
            Route::get('/ustadz/{ustadz}', [UstadzController::class, 'show'])->whereNumber('ustadz');
            Route::get('/kelas', [KelasController::class, 'index']);
            Route::get('/kelas/{kelas}', [KelasController::class, 'show'])->whereNumber('kelas');
            Route::get('/asrama', [AsramaController::class, 'index']);
            Route::get('/asrama/{asrama}', [AsramaController::class, 'show'])->whereNumber('asrama');
        });

        Route::middleware('role:admin,pimpinan,kepala_pengasuhan,ustadz')->group(function (): void {
            Route::get('/streak', [StreakController::class, 'index']);
            Route::get('/santri/{santri}/streak', [StreakController::class, 'show'])
                ->whereNumber('santri');
        });

        Route::middleware('role:admin,ustadz')->group(function (): void {
            Route::get('/rapor-mingguan', [RaporMingguanController::class, 'index']);
            Route::get('/rapor-mingguan/{rapor}', [RaporMingguanController::class, 'show'])
                ->whereNumber('rapor');
            Route::get('/rapor-mingguan/{rapor}/pdf', [RaporMingguanController::class, 'pdf'])
                ->whereNumber('rapor');
        });

        Route::middleware('role:ustadz')->group(function (): void {
            Route::put('/rapor-mingguan/{rapor}/catatan', [RaporMingguanController::class, 'catatan'])
                ->whereNumber('rapor');
            Route::post('/rapor-mingguan/{rapor}/siap', [RaporMingguanController::class, 'siap'])
                ->whereNumber('rapor');
            Route::post('/rapor-mingguan/{rapor}/kirim', [RaporMingguanController::class, 'kirim'])
                ->whereNumber('rapor');
            Route::post('/rapor-mingguan/{rapor}/kirim-ulang', [RaporMingguanController::class, 'kirimUlang'])
                ->whereNumber('rapor');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::get('/pengaturan/rapor', [RaporMingguanController::class, 'settingShow']);
            Route::put('/pengaturan/rapor', [RaporMingguanController::class, 'settingUpdate']);
            Route::put('/pengaturan/sistem', [SystemSettingsController::class, 'update']);
        });

        Route::middleware('role:admin,pimpinan')->group(function (): void {
            Route::get('/pengaturan/sistem', [SystemSettingsController::class, 'show']);
        });

        Route::middleware('role:admin,pimpinan,ustadz,bendahara,wali')->group(function (): void {
            Route::get('/notifikasi', [NotifikasiController::class, 'index']);
            Route::get('/notifikasi/unread-count', [NotifikasiController::class, 'unreadCount']);
            Route::patch('/notifikasi/{notifikasi}/read', [NotifikasiController::class, 'markRead'])
                ->whereNumber('notifikasi');
            Route::post('/notifikasi/read-all', [NotifikasiController::class, 'markAllRead']);
        });

        Route::middleware('role:wali')->group(function (): void {
            Route::post('/device-token', [DeviceTokenController::class, 'store']);
            Route::delete('/device-token', [DeviceTokenController::class, 'destroy']);

            Route::get('/wali/santri', [WaliController::class, 'santri']);
            Route::get('/wali/santri/{santri}/tagihan', [WaliKeuanganController::class, 'tagihan'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/pembayaran', [WaliKeuanganController::class, 'pembayaran'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/tunggakan', [WaliKeuanganController::class, 'tunggakan'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/uang-saku', [WaliUangSakuController::class, 'index'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/aktivitas', [AktivitasController::class, 'waliIndex'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/kehadiran', [KehadiranController::class, 'waliIndex'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/perizinan', [WaliPerizinanController::class, 'index'])
                ->whereNumber('santri');
            Route::post('/wali/santri/{santri}/perizinan', [WaliPerizinanController::class, 'store'])
                ->middleware(['idempotent', 'throttle:10,1'])
                ->whereNumber('santri');
            Route::post('/wali/santri/{santri}/tagihan/{tagihan}/qris', [WaliKeuanganController::class, 'buatQris'])
                ->middleware(['idempotent', 'throttle:10,1'])
                ->whereNumber(['santri', 'tagihan']);
            Route::get('/wali/santri/{santri}/qris/{qris}', [WaliKeuanganController::class, 'statusQris'])
                ->whereNumber(['santri', 'qris']);
            Route::post('/wali/santri/{santri}/qris/{qris}/simulasi-bayar', [WaliKeuanganController::class, 'simulasiBayarQris'])
                ->middleware(['idempotent', 'throttle:10,1'])
                ->whereNumber(['santri', 'qris']);
            Route::get('/wali/santri/{santri}/perizinan/{perizinan}', [WaliPerizinanController::class, 'show'])
                ->whereNumber(['santri', 'perizinan']);
            Route::put('/wali/santri/{santri}/perizinan/{perizinan}', [WaliPerizinanController::class, 'update'])
                ->whereNumber(['santri', 'perizinan']);
            Route::delete('/wali/santri/{santri}/perizinan/{perizinan}', [WaliPerizinanController::class, 'destroy'])
                ->whereNumber(['santri', 'perizinan']);
            Route::get('/wali/santri/{santri}/perizinan/{perizinan}/lampiran', [WaliPerizinanController::class, 'lampiran'])
                ->whereNumber(['santri', 'perizinan']);
            Route::get('/wali/santri/{santri}/pelanggaran', [WaliDisiplinController::class, 'pelanggaran'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/pembinaan', [WaliDisiplinController::class, 'pembinaan'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/poin', [WaliDisiplinController::class, 'poin'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/pembayaran/{pembayaran}/kuitansi', [WaliKeuanganController::class, 'kuitansi'])
                ->whereNumber(['santri', 'pembayaran']);
            Route::get('/wali/santri/{santri}/pembayaran/{pembayaran}/bukti', [WaliKeuanganController::class, 'bukti'])
                ->whereNumber(['santri', 'pembayaran']);
            Route::get('/wali/santri/{santri}/ringkasan', [WaliController::class, 'santriSummary'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/streak', [StreakController::class, 'waliShow'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/rapor', [RaporMingguanController::class, 'waliArsip'])
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}/rapor/{rapor}', [RaporMingguanController::class, 'waliShow'])
                ->whereNumber(['santri', 'rapor']);
            Route::get('/wali/santri/{santri}/rapor/{rapor}/pdf', [RaporMingguanController::class, 'waliPdf'])
                ->whereNumber(['santri', 'rapor']);
            Route::get('/wali/santri/{santri}/ringkasan/export', [WaliController::class, 'ringkasanExport'])
                ->middleware('throttle:export')
                ->whereNumber('santri');
            Route::get('/wali/santri/{santri}', [WaliController::class, 'santriShow'])->whereNumber('santri');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/santri', [SantriController::class, 'store']);
            Route::put('/santri/{santri}', [SantriController::class, 'update'])->whereNumber('santri');
            Route::delete('/santri/{santri}', [SantriController::class, 'destroy'])->whereNumber('santri');

            Route::post('/wali', [WaliController::class, 'store']);
            Route::put('/wali/{wali}', [WaliController::class, 'update'])->whereNumber('wali');
            Route::delete('/wali/{wali}', [WaliController::class, 'destroy'])->whereNumber('wali');

            Route::post('/ustadz', [UstadzController::class, 'store']);
            Route::put('/ustadz/{ustadz}', [UstadzController::class, 'update'])->whereNumber('ustadz');
            Route::delete('/ustadz/{ustadz}', [UstadzController::class, 'destroy'])->whereNumber('ustadz');

            Route::post('/kelas', [KelasController::class, 'store']);
            Route::put('/kelas/{kelas}', [KelasController::class, 'update'])->whereNumber('kelas');
            Route::delete('/kelas/{kelas}', [KelasController::class, 'destroy'])->whereNumber('kelas');

            Route::post('/asrama', [AsramaController::class, 'store']);
            Route::put('/asrama/{asrama}', [AsramaController::class, 'update'])->whereNumber('asrama');
            Route::delete('/asrama/{asrama}', [AsramaController::class, 'destroy'])->whereNumber('asrama');
        });
    });
});
