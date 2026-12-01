# STATUS

**Fase: API saja.** Frontend web & mobile `[DITUNDA]`. Status `[x]` = semua AC API lulus.

Legenda: `[ ]` belum · `[~]` berjalan · `[x]` selesai (semua AC lulus)

| Iterasi | FR | Fitur | Prioritas | Status |
|---|---|---|---|---|
| 1 | FR-01 | Autentikasi, pengguna & hak akses | Must | [x] API saja; AC-01.6 [DITUNDA] |
| 1 | FR-02 | Data induk (santri, wali, ustadz, kelas, asrama) | Must | [x] API saja; AC-02.1–AC-02.7 lulus, impor selesai |
| 2 | FR-03 | Aktivitas harian | Must | [x] API selesai; LP-02 dan validasi batas ayat [DITUNDA] ke FR-11/data surah |
| 2 | FR-04 | Kehadiran & keterlambatan | Must | [ ] |
| 2 | FR-05 | Perizinan keluar/pulang | Must | [x] API selesai; LP-03 dan ekspor [DITUNDA] ke FR-11 |
| 2 | FR-06 | Pelanggaran, poin & pembinaan | Must | [ ] |
| 3 | FR-07 | Tagihan & pembayaran | Must | [x] API selesai; job jatuh tempo dan laporan [DITUNDA] |
| 3 | FR-08 | Uang saku | Must | [x] API selesai; laporan mutasi LP-07 dan ekspor [DITUNDA] ke FR-11 |
| 4 | FR-09 | Notifikasi wali | Must | [~] inti selesai; AC-09.2, AC-09.3, dan AC-09.6 logout/token [DITUNDA] |
| 4 | FR-10 | Dashboard (web & mobile) | Must | [ ] |
| 4 | FR-11 | Laporan & rekapitulasi | Must | [ ] |
| 5 | FR-12 | Audit log, keamanan & backup | Must | [ ] |
| 5 | — | Uji API end-to-end (skenario UAT via API client) | Must | [ ] |
| 6+ | — | Frontend web, aplikasi mobile, UAT & pelatihan di pondok | [DITUNDA] | — |

## Catatan sesi terakhir
FR-01 selesai untuk API saja: Sanctum access/refresh, lockout, manajemen pengguna, middleware role/perubahan kata sandi, dan audit log. 35 tes lulus di SQLite. AC-01.6 tetap [DITUNDA]. D-17 mencatat bahwa tidak ada endpoint FR-01 yang semestinya menolak role admin; tes admin karena itu menguji izin yang diberikan, sementara tes deny dijalankan untuk role yang tidak berhak.

FR-02 selesai untuk API saja. AC-02.1–AC-02.7 termasuk impor XLSX lulus; seluruh suite lulus (71 tes, 396 assertion) di SQLite, dan Pint lulus. `SantriAccessService::santriScope(User)` dapat dipakai FR-03–FR-08 untuk query santri sesuai cakupan role; `waliOwnsSantri(User, int)` memeriksa kepemilikan santri oleh wali login dan harus digunakan agar akses ke anak wali lain menghasilkan 404. Default impor/kredensial dan kontrak ringkasan dicatat pada D-19–D-23. Commit belum dapat dibuat karena workspace tidak memiliki metadata `.git`.

FR-09 tahap inti API selesai: tabel, model, enum, `NotifyService`, provider noop yang dapat ditukar, layanan daftar/baca notifikasi dan token perangkat, endpoint khusus wali, dokumentasi API, dan tes inti dibuat. AC-09.2 (retry push gagal maks. 3 kali dengan backoff) dan AC-09.6 logout/penghapusan token serta pencegahan push ke perangkat yang logout menunggu FCM bersama FR-12; AC-09.3 dan command `tagihan:notifikasi-jatuh-tempo` menunggu FR-07; pemanggilan `notify()` dipasang saat FR-04–FR-08 dikerjakan. `santri.wali_id` tetap wajib seperti FR-02; kondisi relasi wali hilang ditangani defensif dan dicatat pada D-24. Tes akhir `php artisan test --compact` lulus (85 tes, 469 assertion) di SQLite, dan Pint lulus untuk seluruh file PHP yang berubah. Workspace tidak memiliki metadata `.git`, jadi commit tidak dapat dibuat.

FR-07 selesai untuk API saja: jenis tagihan, tagihan satuan/massal, cicilan, void, kuitansi PDF, bukti bayar privat, idempotensi opsional yang direkomendasikan untuk semua klien, audit, notifikasi, tunggakan, ringkasan keuangan santri, dokumentasi request/response, dan AC-07.1–AC-07.9 lulus. Seluruh suite lulus di SQLite (114 tes, 615 assertion); Pint lulus. Asumsi: cicilan diperbolehkan, keringanan memakai nominal per-tagihan dengan keterangan, serta kop kuitansi memakai `PONDOK_NAME` dengan nama generik sebagai default (D-06, D-07, D-10). Command `tagihan:notifikasi-jatuh-tempo` (H-3/lewat tempo) menunggu tahap akhir bersama FR-12; laporan penerimaan/tunggakan dan ekspor menunggu FR-11. FR-08 dapat memakai ulang pola `DB::transaction` dengan hitung ulang saldo di dalam transaksi, middleware `Idempotency-Key` per user/endpoint, dan void tanpa menghapus baris serta menghitung ulang status turunan. Workspace tidak memiliki metadata `.git`, sehingga commit tidak dapat dibuat.

FR-08 selesai untuk API saja: ledger uang saku, mutasi/void, saldo ringkasan, filter dan paginasi, pembatasan role, idempotensi, audit, notifikasi wali, seeder dev, serta dokumentasi HTTP. AC-08.1–AC-08.6 dan tes validasi/otorisasi/notifikasi lulus; seluruh suite SQLite lulus (145 tes, 736 assertion), Pint lulus. `hitungSaldo(santriId)` menghitung langsung dari transaksi non-void; `saldo_setelah` hanya cache riwayat. Berbeda dari FR-07 yang menghitung ulang status tagihan, void uang saku memutar ulang ledger non-void menurut urutan ID, mengaudit perubahan cache setelahnya, dan membatalkan void bila saldo pada titik mana pun negatif. Asumsi status santri lulus/keluar dan identitas notifikasi void dicatat pada D-25/D-26. D-14 dipakai apa adanya: batas tarik harian tanpa batas dan tidak diimplementasikan. Laporan mutasi LP-07 beserta ekspor ditunda ke FR-11.

FR-03 selesai untuk API saja: master `jenis_kegiatan`, aktivitas tunggal/massal atomik, detail tahfidz, filter/riwayat wali, pembatasan santri binaan, koreksi 7 hari, audit, seeder pengembangan, dan dokumentasi HTTP. AC-03.1–AC-03.6 serta tes validasi, role, histori nonaktif, filter, query count, dan seeder lulus di SQLite; seluruh suite lulus (164 tes, 879 assertion) dan Pint lulus. Kegiatan tanpa aktivitas dihapus permanen; yang telah dipakai dinonaktifkan agar riwayat tetap utuh. Koreksi dibatasi pada ringkasan/detail dan validasi batas ayat per surah menunggu data surah (D-09, D-28); laporan LP-02 ditunda ke FR-11. Konflik hak akses admin pada matriks diperbaiki dan dicatat pada D-27. FR-04 dapat memakai tabel/model `JenisKegiatan` yang sama tanpa menambah kolom kehadiran; input kehadiran perlu membatasi santri melalui `SantriAccessService::santriScope(User)`.

FR-05 selesai untuk API saja: migrasi/model/factory/seeder perizinan, enum jenis/status, service transisi dan konflik rentang, audit/notifikasi, API pengurus dan wali, blok ringkasan santri, dan `docs/api/FR-05.http`. Matriks seluruh transisi, role/IDOR, D-08, tanggal terlambat, izin aktif, filter, no-N+1, seeder, serta integrasi `izinAktifPadaTanggal()` untuk FR-04 lulus. Seluruh suite SQLite lulus (223 tes, 1.115 assertion) dan Pint lulus. Asumsi D-08: durasi adalah selisih tanggal tanpa inklusif; batas >= 3 hari berlaku ke semua jenis izin; berangkat boleh kapan saja sesudah disetujui. Rekap perizinan LP-03/ekspornya ditunda ke FR-11; pengisian status `izin` pada kehadiran ditunda ke FR-04. FR-04 memanggil `app(PerizinanService::class)->izinAktifPadaTanggal($santriIds, $tanggalCarbon)` dan menerima koleksi Eloquent berkunci `santri_id`.
