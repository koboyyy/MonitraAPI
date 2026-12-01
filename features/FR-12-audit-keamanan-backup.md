# FR-12 — Audit Log, Keamanan & Backup
Fase: API saja · Prioritas: Must · Iterasi 5 (audit log dibangun sejak FR-01) · Aktor: admin, pimpinan (R) · Rujukan: docs/04 NFR-02/03/05/09

## Requirements
- 12.1 Middleware/service `audit()` mencatat create/update/delete/void/login/login_gagal/export/approve dengan sebelum/sesudah (JSON), user, IP, user-agent.
- 12.2 Endpoint audit log (admin, pimpinan): filter pengguna, aksi, entitas, tanggal; read-only; tidak ada ubah/hapus lewat aplikasi.
- 12.3 Hardening: security headers (middleware), rate limit (docs/03), validasi lewat Form Request, output escaping, query terparameter (Eloquent/Query Builder), CORS dibatasi, token Sanctum tersimpan sebagai hash dan dapat dicabut.
- 12.4 Sanitasi log: tidak mencatat password/token/isi bukti bayar.
- 12.5 Backup DB otomatis harian (command `db:backup`: salinan konsisten file SQLite via `VACUUM INTO`, dikompres), retensi 14 hari; prosedur restore terdokumentasi dan diuji.
- 12.6 Kontrol akses file upload: diunduh lewat endpoint terotorisasi (bukan URL statis publik).
- 12.7 Health check `GET /healthz` (tanpa data sensitif).

## Endpoint
`GET /api/v1/audit-log?…` (admin, pimpinan). Jadwal: `db:backup` pukul 02:00 WIB (Scheduler).

## Acceptance Criteria
- AC-12.1 Setiap kategori aksi di 12.1 menghasilkan entri audit dengan sebelum/sesudah benar.
- AC-12.2 Entri audit tidak dapat diubah/dihapus via API/UI (tidak ada endpoint tulis).
- AC-12.3 Role selain admin/pimpinan → 403 pada audit log.
- AC-12.4 Password/token tidak pernah muncul di audit_log atau log aplikasi (uji grep terhadap data uji).
- AC-12.5 Uji keamanan: SQLi, XSS tersimpan (payload dikembalikan apa adanya sebagai data, tanpa eksekusi), IDOR wali, upload berbahaya → semuanya ditolak.
- AC-12.6 Backup terbuat harian, restore pada DB kosong menghasilkan data yang sama (checksum jumlah baris tabel kunci).
- AC-12.7 Bukti bayar hanya dapat diunduh oleh role berhak / wali pemilik.
