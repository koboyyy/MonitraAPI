# STATUS

**Fase: API saja.** Frontend web & mobile `[DITUNDA]`. `[x]` = semua AC API lulus. Legenda: `[ ]` belum · `[~]` berjalan.

| Iterasi | FR | Fitur | Prioritas | Status |
|---|---|---|---|---|
| 1 | FR-01 | Autentikasi, pengguna & hak akses | Must | [x] |
| 1 | FR-02 | Data induk (santri, wali, ustadz, kelas, asrama) | Must | [x] |
| 1 | FR-09 (inti) | Notifikasi: tabel, NotifyService, endpoint wali | Must | [x] |
| 2 | FR-07 | Tagihan & pembayaran | Must | [x] |
| 2 | FR-08 | Uang saku | Must | [x] |
| 3 | FR-03 | Aktivitas harian | Must | [x] |
| 3 | FR-05 | Perizinan (sesuai brief SantriLink) | Must | [x] |
| 3 | FR-04 | Kehadiran & keterlambatan | Must | [x] |
| 3 | FR-06 | Pelanggaran, poin & pembinaan | Must | [x] |
| 4 | FR-10 | Dashboard & ringkasan | Must | [x] |
| 4 | FR-11 | Laporan & ekspor | Must | [x] |
| 5 | FR-12 | Audit, keamanan, backup + sisa FR-09 + E2E | Must | [x] |
| 6 | FR-14 | Streak subuh & lencana | Must (fase 2) | [x] |
| 6 | FR-15 | Rapor mingguan otomatis | Must (fase 2) | [x] |
| — | FR-13 | Donasi online (belum ditulis; bergantung D-35) | Usulan | [ ] |
| 7 | FR-16 | Pendaftaran mandiri oleh wali (pengembangan lokal) | Must | [x] |
| — | — | Frontend web, aplikasi mobile, UAT & pelatihan | [DITUNDA] | — |

## Catatan sesi terakhir
FR-05 selesai: kontrak status/realisasi baru, CRUD wali, transisi berotorisasi, lampiran privat, notifikasi/audit, materialisasi kehadiran, command/scheduler, migrasi data lama, dan LP-03/riwayat hilir diperbarui. Kontrak lama kompatibel pada migrasi dan pemanggil yang sudah ada. Kontrak perizinan baru tercatat di `docs/api/FR-05.http`. Berikutnya: FR-04.
FR-14 selesai: streak subuh, lencana, endpoint wali/pengurus, ringkasan santri, event/job/command/scheduler, audit, konfigurasi kode sistem, dan dokumentasi API ditambahkan. Berikutnya: FR-15.
FR-12 selesai: push FCM/noop, status push skipped, logout per perangkat, audit append-only/redaksi, endpoint audit/status backup, security headers/CORS/throttle, health check, backup restore SQLite, retensi jadwal 02:00, serta dokumentasi operasional. Verifikasi test terarah hijau.
FR-15 selesai: tabel rapor/pengaturan, scheduler/catch-up, builder sumber, snapshot/status, catatan ustadz, PDF, pengaturan admin, endpoint pengurus/wali, notifikasi dan audit rapor. Kontrak API terdokumentasi di `docs/api/FR-15.http`. Arsip wali menyertakan `id` rapor untuk dipakai di endpoint detail/PDF. Skor demo Wali Dev 1 pada `skor_karakter.pilar` berisi skor 0-100 untuk ibadah harian, kedisiplinan, tahfidz, dan kehadiran; provider produksi tetap `NullSkorKarakterProvider` sampai fitur skor dibangun.
FR-16 selesai: `POST /api/v1/auth/register/wali` lokal, akun tambahan pada profil wali berdasarkan NIS, audit, login email, pembatasan akses dan notifikasi. Pendaftaran tetap nonaktif di lingkungan selain `local` sampai verifikasi pengurus ditambahkan; kontrak ada di `docs/api/FR-16.http`.
Perbaikan FR-07: endpoint `DELETE /api/v1/jenis-tagihan/{id}` kini menonaktifkan jenis tagihan secara aman (bukan hard delete), lengkap audit dan role bendahara; validasi keringanan tagihan kini membandingkan nominal akhir dengan nominal default.
Alur QRIS demo FR-07 ditambahkan untuk wali: buat permintaan, lihat status, dan simulasi pembayaran berhasil; pembayaran menghasilkan kuitansi, audit, notifikasi, dan pembaruan status tagihan.
Perbaikan FR-01: admin kini dapat mereset sandi akun wali; reset mengembalikan password sementara, mewajibkan ganti sandi, mencabut token lama, dan mencatat audit.
Perbaikan FR-06: `POST /api/v1/santri/{id}/peringatan/tutup` menutup status peringatan secara terpisah dari poin. Status kembali aktif bila total poin atau ambang berubah; kontrak `status_peringatan` tersedia pada ringkasan poin dan daftar perlu pembinaan.
