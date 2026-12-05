# FR-12 — Audit Log, Keamanan, Backup + Sisa FR-09 + Uji End-to-End
Fase: API saja (tahap akhir fase 1) · Prioritas: Must · Iterasi 5 · Rujukan: docs/01 (Audit log), docs/02 (audit_log, notifikasi, device_token, personal_access_tokens), docs/04 (NFR-02/03/05/09, skenario E2E), D-03, D-12, D-16
Prasyarat: FR-01..FR-11 dan FR-09 inti.

## A. Sisa FR-09 (notifikasi nyata)
- 12.1 `FcmPushProvider` (kreait/laravel-firebase) mengimplementasikan `PushProvider`; `PUSH_DRIVER=noop|fcm|log` (default noop; test pakai fake). `FIREBASE_CREDENTIALS` di .env, tak pernah di-commit. Kontrak `NotifyService` tak berubah.
- 12.2 Job `SendPushNotification` (queue database, tries 3, backoff 60/300/900 dtk, unik per notifikasi): kirim ke semua token wali; token tak valid dihapus; ≥1 berhasil → `sent`; gagal sementara → retry; gagal akhir → `failed` + log tanpa token lengkap; tanpa token → `skipped` (nilai baru enum PushStatus). Payload tanpa data sensitif.
- 12.3 Command `tagihan:notifikasi-jatuh-tempo` (harian 07:00 Asia/Jakarta, withoutOverlapping, `--tanggal=`): tagihan belum|sebagian bukan dibatalkan, santri aktif; jatuh tempo = hari ini+3 → `TAGIHAN_H3`; < hari ini → `TAGIHAN_LEWAT_TEMPO`; dedup FR-09 menjamin sekali per tagihan per tahap; chunkById 200.
- 12.4 Logout menerima `device_token` opsional → hapus token perangkat itu.

## B. Audit, hardening, backup
- 12.5 `AuditService` + `Redactor` rekursif (password, password_awal, token, authorization, secret, key → `[disembunyikan]`). Model `AuditLog` append-only (updating/deleting melempar exception; tanpa rute tulis). Cakupan aksi: create, update, delete, void, login, login_gagal, export, approve; audit seluruh FR dengan daftar rute mutasi → aksi.
- 12.6 `GET /audit-log` (admin, pimpinan; filter user_id, aksi, entitas, entitas_id, dari, sampai; paginasi).
- 12.7 Security headers (nosniff, DENY, no-referrer, CSP `default-src 'none'`, `Cache-Control: no-store` terautentikasi, HSTS di produksi). CORS dari `CORS_ORIGINS`; wildcard di production → boot gagal. Throttle: ekspor 10/mnt, ganti/reset password 5/mnt, upload 20/mnt (+`Retry-After`).
- 12.8 Ganti/reset password mencabut token lama; nonaktif mencabut semua token. `$fillable` eksplisit di semua model (tanpa `$guarded=[]`); controller hanya `validated()`. Allowlist kolom sort/filter (tak dikenal → 422). Upload: validasi isi (finfo), allowlist jpg/png/pdf, ≤2 MB, nama acak, disk privat. Ekspor XLSX: cegah formula injection; PDF ter-escape. APP_DEBUG=false tak membocorkan stack/SQL/path. `composer audit` bersih (temuan dilaporkan).
- 12.9 `GET /healthz` (tanpa auth; cek DB; non-200 bila DB mati; tanpa versi/env). `docs/ops/README.md`: .env produksi, cron `schedule:run`, queue worker, izin berkas SQLite, WAL, HTTPS, checklist go-live, cek backup, restore.
- 12.10 `db:backup` (02:00 Asia/Jakarta): `VACUUM INTO` (hanya di kelas `SqliteBackup`, pengganti MySQL di D-16) → ZIP (`database.sqlite`, unggahan privat, `manifest.json` {waktu, versi, sha256_database, jumlah_baris tabel kunci}); simpan `storage/app/backups` (privat); retensi 14 hari tetapi minimal 3 terbaru tersisa; gagal → exit non-zero, backup lama tak dihapus; temp dibersihkan (finally).
- 12.11 `db:restore {berkas} {--target=} {--force}`: verifikasi manifest+sha256, simpan salinan pengaman, `artisan down` bila menimpa DB hidup, verifikasi jumlah baris; production tanpa `--force` ditolak.
- 12.12 `GET /sistem/status-backup` (admin, pimpinan): terakhir, ukuran, jumlah, `ok|terlambat` (>26 jam); tanpa path server. Offsite & enkripsi → D-12.

## C. Uji end-to-end
- 12.13 `tests/Feature/E2E/SkenarioTest.php` menjalankan 8 skenario docs/04 berurutan lewat HTTP (data dibangun lewat API kecuali admin awal); tiap skenario memeriksa audit_log dan notifikasi.

## Acceptance Criteria
- AC-09.2 Push: gagal sementara di-retry (2× gagal lalu sukses → sent); gagal 3× → failed; tanpa token → skipped; token invalid terhapus; transaksi bisnis tak terpengaruh; tanpa jaringan nyata.
- AC-09.3 Command jatuh tempo: H-3 & lewat tempo tepat 1× per tagihan per tahap; jalan dua kali tetap 1; lunas/dibatalkan/santri nonaktif dilewati; query konstan antar chunk.
- AC-09.6 Logout dengan `device_token` menghapus token itu; push berikutnya tak dikirim ke perangkat itu; perangkat lain tetap.
- AC-12.1 Tiap aksi (8 jenis) menghasilkan audit dengan sebelum/sesudah benar (data provider lewat endpoint nyata).
- AC-12.2 Tak ada endpoint tulis/hapus audit; ubah/hapus model AuditLog melempar exception.
- AC-12.3 Role selain admin/pimpinan pada `/audit-log` & `/sistem/status-backup` → 403.
- AC-12.4 Tak ada password/token/password_awal teks asli di audit_log maupun `storage/logs` (scan); Redactor menangani kunci bersarang.
- AC-12.5 Keamanan: SQLi pada q/filter/sort di semua endpoint list (tak 500/bocor; sort asing 422); XSS tersimpan dikembalikan sebagai data JSON dengan nosniff; sapuan IDOR semua `GET /wali/santri/{id}/...` → 404; upload berbahaya (PHP bernama .jpg, ekstensi ganda, >2 MB, `../`) ditolak; mass assignment (is_void, saldo_setelah, poin, dicatat_oleh, role, is_active) diabaikan; formula injection aman di XLSX; APP_DEBUG=false tanpa stack/SQL/path.
- AC-12.5b Struktural: setiap rute `/api/v1` kecuali allowlist (login, refresh, healthz) punya auth + EnsurePasswordChanged + throttle; rute pengurus punya role/policy; refleksi `$fillable`; header keamanan hadir; CORS menolak origin asing; wildcard production menolak boot; rate limit login & ekspor → 429 + Retry-After.
- AC-12.6 Backup berisi DB, unggahan, manifest; restore ke `--target` sementara cocok (jumlah baris + sha256); ZIP/manifest rusak ditolak; retensi (>14 hari dihapus, 3 terbaru tetap); gagal tak menghapus lama; jadwal 02:00 terdaftar.
- AC-12.7 Bukti bayar hanya diunduh role berhak/wali pemilik; tak ada URL publik langsung.
- AC-12.8 `/sistem/status-backup` ok/terlambat sesuai 26 jam; `/healthz` tanpa auth, tanpa kebocoran, non-200 bila DB mati.
- AC-12.9 E2E: kedelapan skenario hijau.

## Ditunda
Backup offsite/enkripsi, monitoring eksternal, rotasi kunci, WAF, Redis/Horizon, pengerasan server, pindah MySQL (D-16), WhatsApp/SMS (D-03). Temuan keamanan di FR lain diperbaiki di tempatnya (service asal) dengan test regresi dan dicatat di STATUS.md.
