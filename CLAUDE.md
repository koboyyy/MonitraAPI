# CLAUDE.md — Aplikasi Monitoring Aktivitas, Kedisiplinan, dan Keuangan Santri

> Baca file ini dulu. Lalu `STATUS.md`. Lalu **hanya** `features/FR-xx` yang sedang dikerjakan; dokumen `docs/` hanya bagian yang ditunjuk di baris *Rujukan* file FR itu. Template prompt: `PROMPT.md`.

## Ringkasan
Sistem digitalisasi pencatatan aktivitas harian, kedisiplinan (kehadiran, perizinan, pelanggaran/pembinaan), dan keuangan (SPP, tagihan, uang saku) santri pada satu pondok pesantren mitra (Politeknik Negeri Bengkalis sebagai sponsor).
- Klien web (pengurus: admin, pimpinan, kepala pengasuhan, bendahara, ustadz) dan klien mobile Android (wali santri; hanya menulis perizinan anaknya) akan mengonsumsi satu REST API yang sama.
- Metode: Extreme Programming (iterasi pendek, test di setiap fitur).

## FASE SAAT INI: API SAJA
Hanya backend REST API yang dibangun. **Jangan** membuat frontend web (EJS/Tailwind/halaman/sesi cookie/CSRF) maupun aplikasi mobile. Semua requirement berbasis layar di `features/` dibaca sebagai **kontrak data/endpoint** untuk klien kelak. Bagian yang menunggu frontend ditandai `[DITUNDA]`.

## Stack (keputusan D-01 di `docs/05-open-questions.md`)
| Lapisan | Pilihan |
|---|---|
| Backend | **Laravel** (versi stabil terbaru; PHP sesuai persyaratannya), Eloquent ORM |
| Database | **SQLite sementara** (file `database/database.sqlite`); rencana pindah ke MySQL kelak (D-16) |
| Auth API | Laravel Sanctum: access token 15 mnt + refresh token 7 hari (ability `refresh`, dirotasi) untuk semua role |
| Validasi | Form Request (pesan Bahasa Indonesia) |
| Respons | API Resource + exception handler terpusat (format `docs/03`) |
| Notifikasi push | Firebase Cloud Messaging via `kreait/laravel-firebase` (tahap akhir) |
| Ekspor | `barryvdh/laravel-dompdf` (PDF), `maatwebsite/excel` (XLSX) |
| Job & jadwal | Laravel Scheduler + Queue (driver `database`) |
| Test | Pest (atau PHPUnit), Feature test untuk endpoint |
| Dokumentasi API | `docs/api/FR-xx.http` per fitur |
| Frontend / Mobile | **[DITUNDA]** (web pengurus; Android Kotlin + Compose untuk wali) |

Arsitektur berlapis: route → controller (tipis) → **Service** (aturan bisnis, `app/Services`) → Eloquent. Service bebas dari konsep HTTP/Request agar dapat dipakai klien mana pun.

## Aturan khusus SQLite (agar mudah pindah ke MySQL)
- Wajib **portabel**: hanya Eloquent/Query Builder dan Schema Builder; **tanpa raw SQL** khusus SQLite/MySQL (fungsi tanggal, `GROUP_CONCAT`, dll.). Hitung tanggal dengan Carbon, bukan fungsi DB.
- Enum disimpan sebagai `string` + validasi di aplikasi/PHP Enum (bukan tipe enum DB). Uang `integer`. JSON via cast `array`.
- Aktifkan `foreign_key_constraints`, mode WAL, dan `busy_timeout` di konfigurasi koneksi SQLite.
- SQLite tidak punya kunci baris: **jangan mengandalkan `lockForUpdate()`**. Operasi keuangan (pembayaran, uang saku, nomor kuitansi) dibungkus `DB::transaction` (mode IMMEDIATE bila tersedia) + constraint unik + retry bila bentrok.
- Semua test berjalan di SQLite in-memory/file terpisah. Sebelum pindah ke MySQL: jalankan seluruh test suite pada MySQL (lihat D-16).

## Aturan keras (tidak boleh dilanggar)
1. **Wali terbatas pada anaknya.** Satu-satunya data yang boleh ditulis wali: perizinan anaknya (ubah/hapus hanya saat `menunggu`), token perangkat, profil dan kata sandi sendiri; selain itu read-only. Semua endpoint `/api/v1/wali/*` wajib memfilter `santri.wali_id = wali milik user login`. Akses santri milik wali lain → 404 (bukan 403). Tulis test IDOR untuk setiap endpoint wali.
2. **Role check di middleware/Policy**, validasi bisnis di Service, bukan di controller.
3. **Uang = integer rupiah** (tanpa desimal/float). Format tampilan `Rp 1.500.000`.
4. **Keuangan tidak boleh hard delete.** Pembayaran dan transaksi uang saku hanya bisa di-*void* (dengan alasan); koreksi = transaksi baru.
5. **Setiap mutasi tulis `audit_log`** (siapa, aksi, entitas, sebelum/sesudah).
6. **Tanpa integrasi eksternal** (payment gateway, bank, sistem pemerintah). Pembayaran dicatat manual oleh bendahara. Satu-satunya integrasi eksternal: FCM (push). Keputusan payment gateway (brief SantriLink) tertunda: D-35.
7. **Di luar cakupan:** penilaian akademik/rapor mata pelajaran, kepegawaian, fitur offline-first.
8. Zona waktu `Asia/Jakarta`; tanggal tampil `DD/MM/YYYY`; seluruh UI & pesan error **Bahasa Indonesia**.
9. Jangan menebak. Jika spesifikasi kosong/ambigu: pakai default yang paling konservatif, catat di `docs/05-open-questions.md`, lanjutkan.
10. Tidak ada secret di repo; konfigurasi lewat `.env` (`.env.example` wajib ada; `DB_CONNECTION=sqlite`).
11. **API-first:** tidak ada logika bisnis di controller; tidak ada HTML/view; respons selalu JSON (kecuali unduhan ekspor/kuitansi/file berotorisasi).
12. Kontrak API stabil: jangan ubah bentuk respons yang sudah didokumentasikan tanpa mencatatnya di `STATUS.md`.

## Protokol agen (hemat token, berlaku untuk semua FR)
1. Baca hanya: `CLAUDE.md`, `STATUS.md`, file FR yang dikerjakan. Dokumen `docs/` hanya bagian yang ditunjuk baris *Rujukan* FR. Jangan memuat seluruh `docs/`.
2. Satu FR per sesi. Prasyarat di `STATUS.md` belum `[x]` → berhenti dan laporkan.
3. Selama pengerjaan jalankan hanya test FR itu (`php artisan test --filter=...`). Suite penuh SEKALI di akhir (dan setelah perubahan lintas-FR).
4. Jangan membaca ulang berkas yang sudah dibaca; ubah berkas dengan edit/str_replace, bukan menulis ulang utuh; batasi output perintah (`| tail -30`).
5. Panggil service yang sudah ada; jangan menyalin rumus. Kontrak API tak berubah tanpa dicatat di `STATUS.md`.
6. Ambigu → default paling konservatif, catat di `docs/05-open-questions.md`, lanjutkan.
7. Jalankan Pint; commit kecil (`feat|fix|test|refactor(FR-xx): ...`).
8. Ringkasan akhir maksimal 15 baris: berkas dibuat/diubah, hasil test, asumsi, titik sambung ke FR berikutnya.

## Alur kerja per fitur
1. Baca `features/FR-xx.md` (+ bagian `docs/` yang ditunjuknya).
2. Buat migrasi → test Pest (dari kriteria `AC-xx.n`, nama test memuat ID) → Service → Form Request/Controller/Resource/route → `docs/api/FR-xx.http`.
3. Test hijau untuk semua AC (kecuali yang `[DITUNDA]`) sebelum lanjut. Centang di `STATUS.md`.
4. Commit kecil: `feat(FR-05): …`, `test(FR-05): …`.

## Definition of Done
- Semua AC fitur lulus (otomatis bila memungkinkan).
- Role matrix di `docs/01-actors-roles.md` ditegakkan & dites (allow + deny).
- Contoh request/respons tiap endpoint tersedia di `docs/api/FR-xx.http`.
- Audit log tercatat; tidak ada N+1 query pada list (eager loading); paginasi aktif.
- Suite penuh hijau (sekali di akhir). `STATUS.md` diperbarui.

## Peta dokumen
| File | Isi | Kapan dibaca |
|---|---|---|
| docs/00-overview | Tujuan, ruang lingkup, batasan, asumsi, glosarium | Sekali di awal |
| docs/01-actors-roles | Aktor + matriks hak akses | Setiap fitur (cek role) |
| docs/02-data-model | Entitas, kolom, relasi, enum | Saat migrasi/query |
| docs/03-api-conventions | Format API, error, auth, paginasi | Saat membuat endpoint |
| docs/04-nfr-and-testing | NFR, strategi & checklist uji | Saat test / hardening |
| docs/05-open-questions | Keputusan tertunda + default | Saat ragu |
| PROMPT.md | Template prompt per fitur | Saat memulai sesi |
