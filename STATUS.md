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
FR-15 selesai: tabel rapor/pengaturan, scheduler/catch-up, builder sumber, snapshot/status, catatan ustadz, PDF, pengaturan admin, endpoint pengurus/wali, notifikasi dan audit rapor. Kontrak API terdokumentasi di `docs/api/FR-15.http`.
FR-16 selesai: `POST /api/v1/auth/register/wali` lokal, akun tambahan pada profil wali berdasarkan NIS, audit, login email, pembatasan akses dan notifikasi. Pendaftaran tetap nonaktif di lingkungan selain `local` sampai verifikasi pengurus ditambahkan; kontrak ada di `docs/api/FR-16.http`.
