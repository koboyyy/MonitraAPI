# Referensi Endpoint API Monetra

Katalog ini merangkum seluruh route API yang terdaftar di `routes/api.php`. Prefix API adalah `/api/v1`. Untuk contoh request, respons, dan error gunakan file `.http` pada tiap fitur; dokumentasi autentikasi tersedia di [FR-01-auth.md](./FR-01-auth.md).

## Konvensi Umum

- Semua endpoint menerima dan mengembalikan JSON, kecuali endpoint unduhan/berkas yang mengembalikan file.
- Endpoint terproteksi memakai `Authorization: Bearer <access-token>`. Login tidak memakai token; refresh hanya menerima refresh token.
- Role pada tabel adalah role yang diizinkan oleh middleware. Kombinasi role lain ditolak.
- `:id` atau `:santri` adalah parameter ID numerik.
- Endpoint wali hanya mengakses santri milik wali yang sedang login. Santri milik wali lain menghasilkan `404`.
- Daftar umumnya menerima `page` dan `per_page` (maksimum 100). Filter yang tersedia dijelaskan pada contoh `.http` masing-masing fitur.
- Mutasi umumnya tercatat di audit log. Mutasi pembayaran dan uang saku memakai void, bukan hard delete.
- Error mengikuti bentuk `{ "error": { "code": "...", "message": "...", "details": [...] } }`. Kode utama: `UNAUTHENTICATED` (401), `FORBIDDEN` (403), `NOT_FOUND` (404), `CONFLICT` (409), `VALIDATION_ERROR` (422), dan `RATE_LIMITED` (429).

## Postman

Impor [Monetra_API.postman_collection.json](../../postman/collections/Monetra_API.postman_collection.json) melalui **Import** di Postman, lalu atur variabel `base_url` (default `http://localhost:8000/api/v1`), `login_username`, dan `login_password`. Environment lokal tersedia di [Monetra_Local.postman_environment.json](../../postman/environments/Monetra_Local.postman_environment.json). Jalankan request **Login with username or email** untuk menyimpan access/refresh token; access token juga disimpan otomatis sesuai role akun. Untuk menguji endpoint dengan role berbeda, login dengan akun role tersebut. Sesuaikan ID contoh dengan data pada server pengujian.

Koleksi ini mengemas request dari file `.http` di bawah. File `.http` tetap menjadi referensi utama untuk contoh respons dan validasi kontrak.

## Daftar Dokumentasi Request/Response

| Fitur | Contoh REST Client |
|---|---|
| FR-01 Autentikasi, pengguna, dan hak akses | [FR-01.http](./FR-01.http) |
| FR-02 Data induk | [FR-02.http](./FR-02.http) |
| FR-03 Aktivitas harian | [FR-03.http](./FR-03.http) |
| FR-04 Kehadiran dan keterlambatan | [FR-04.http](./FR-04.http) |
| FR-05 Perizinan | [FR-05.http](./FR-05.http) |
| FR-06 Pelanggaran dan pembinaan | [FR-06.http](./FR-06.http) |
| FR-07 Tagihan dan pembayaran | [FR-07.http](./FR-07.http) |
| FR-08 Uang saku | [FR-08.http](./FR-08.http) |
| FR-09 Notifikasi web dan wali | [FR-09.http](./FR-09.http) |
| FR-10 Dashboard dan ringkasan santri | [FR-10.http](./FR-10.http) |
| FR-11 Laporan dan ekspor | [FR-11.http](./FR-11.http) |
| FR-12 Audit log, keamanan, dan backup | [FR-12.http](./FR-12.http) |
| FR-14 Streak dan lencana | [FR-14.http](./FR-14.http) |
| FR-15 Rapor mingguan | [FR-15.http](./FR-15.http) |

## FR-01 — Autentikasi, Pengguna, dan Hak Akses

| Method | Path | Role |
|---|---|---|
| `POST` | `/auth/login` | Publik |
| `POST` | `/auth/refresh` | Semua role, refresh token |
| `POST` | `/auth/logout` | Semua role, access token |
| `GET` | `/auth/me` | Semua role |
| `PUT` | `/auth/password` | Semua role |
| `GET` | `/users` | `admin`, `pimpinan` |
| `GET` | `/users/{user}` | `admin`, `pimpinan` |
| `POST` | `/users` | `admin` |
| `PUT` | `/users/{user}` | `admin` |
| `POST` | `/users/{user}/reset-password` | `admin` |
| `PATCH` | `/users/{user}/status` | `admin` |

Detail kontrak autentikasi ada di [FR-01-auth.md](./FR-01-auth.md).

## FR-02 — Data Induk

### Santri

| Method | Path | Role |
|---|---|---|
| `GET` | `/santri` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `GET` | `/santri/{santri}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `POST` | `/santri` | `admin` |
| `PUT` | `/santri/{santri}` | `admin` |
| `DELETE` | `/santri/{santri}` | `admin` (mengarsipkan sebagai status `keluar`) |
| `GET` | `/santri/import/template` | `admin` |
| `POST` | `/santri/import` | `admin` |

### Wali, ustadz, kelas, dan asrama

Untuk masing-masing path koleksi dan resource berikut, `GET` tersedia bagi `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, dan `ustadz`; `POST`, `PUT`, serta `DELETE` hanya bagi `admin`.

| Resource | Collection | Detail |
|---|---|---|
| Wali | `/wali` | `/wali/{wali}` |
| Ustadz | `/ustadz` | `/ustadz/{ustadz}` |
| Kelas | `/kelas` | `/kelas/{kelas}` |
| Asrama | `/asrama` | `/asrama/{asrama}` |

Ringkasan staf `GET /santri/{santri}/ringkasan` dijelaskan pada [FR-10](#fr-10--dashboard-dan-ringkasan-santri).

## FR-03 — Aktivitas Harian

### Master jenis kegiatan

| Method | Path | Role |
|---|---|---|
| `GET` | `/jenis-kegiatan` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `GET` | `/jenis-kegiatan/{jenis_kegiatan}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `POST` | `/jenis-kegiatan` | `admin` |
| `PUT` | `/jenis-kegiatan/{jenis_kegiatan}` | `admin` |
| `DELETE` | `/jenis-kegiatan/{jenis_kegiatan}` | `admin` |

### Aktivitas

| Method | Path | Role |
|---|---|---|
| `GET` | `/aktivitas` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/aktivitas/{aktivitas}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/aktivitas` | `admin`, `ustadz` |
| `POST` | `/aktivitas/bulk` | `admin`, `ustadz` |
| `PUT` | `/aktivitas/{aktivitas}` | `admin`, `kepala_pengasuhan`, `ustadz` |
| `DELETE` | `/aktivitas/{aktivitas}` | `admin` |
| `GET` | `/wali/santri/{santri}/aktivitas` | `wali`, anak sendiri |

## FR-04 — Kehadiran dan Keterlambatan

| Method | Path | Role |
|---|---|---|
| `GET` | `/kehadiran` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/kehadiran/rekap` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/kehadiran/{kehadiran}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/kehadiran/form` | `admin`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/kehadiran` | `kepala_pengasuhan`, `ustadz` |
| `POST` | `/kehadiran/bulk` | `kepala_pengasuhan`, `ustadz` |
| `PUT` | `/kehadiran/{kehadiran}` | `kepala_pengasuhan`, `ustadz` |
| `GET` | `/wali/santri/{santri}/kehadiran` | `wali`, anak sendiri |

## FR-05 — Perizinan

| Method | Path | Role |
|---|---|---|
| `GET` | `/perizinan` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/perizinan/aktif` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/perizinan/{perizinan}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/perizinan` | `admin`, `kepala_pengasuhan` |
| `PUT` | `/perizinan/{perizinan}` | `admin`, `kepala_pengasuhan` |
| `POST` | `/perizinan/{perizinan}/berangkat` | `admin`, `kepala_pengasuhan` |
| `POST` | `/perizinan/{perizinan}/kembali` | `admin`, `kepala_pengasuhan` |
| `POST` | `/perizinan/{perizinan}/batal` | `admin`, `kepala_pengasuhan` |
| `POST` | `/perizinan/{perizinan}/setujui` | `kepala_pengasuhan`, `pimpinan` |
| `POST` | `/perizinan/{perizinan}/tolak` | `kepala_pengasuhan`, `pimpinan` |
| `GET` | `/wali/santri/{santri}/perizinan` | `wali`, anak sendiri |

## FR-06 — Pelanggaran, Poin, dan Pembinaan

### Master jenis pelanggaran

| Method | Path | Role |
|---|---|---|
| `GET` | `/jenis-pelanggaran` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/jenis-pelanggaran/{jenis_pelanggaran}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/jenis-pelanggaran` | `kepala_pengasuhan` |
| `PUT` | `/jenis-pelanggaran/{jenis_pelanggaran}` | `kepala_pengasuhan` |
| `DELETE` | `/jenis-pelanggaran/{jenis_pelanggaran}` | `kepala_pengasuhan` |

### Pelanggaran dan pembinaan

Untuk masing-masing resource `/pelanggaran` dan `/pembinaan`:

| Method | Path | Role |
|---|---|---|
| `GET` | `/{resource}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/{resource}/{id}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/{resource}` | `ustadz`, `kepala_pengasuhan` |
| `PUT` | `/{resource}/{id}` | `kepala_pengasuhan` |
| `DELETE` | `/{resource}/{id}` | `kepala_pengasuhan` |

`{resource}` adalah `pelanggaran` atau `pembinaan`; parameter resource aktual masing-masing bernama `{pelanggaran}` dan `{pembinaan}`.

### Ambang poin dan ringkasan disiplin

| Method | Path | Role |
|---|---|---|
| `GET` | `/ambang-poin` | `admin`, `pimpinan`, `kepala_pengasuhan` |
| `GET` | `/ambang-poin/{ambang_poin}` | `admin`, `pimpinan`, `kepala_pengasuhan` |
| `POST` | `/ambang-poin` | `admin` |
| `PUT` | `/ambang-poin/{ambang_poin}` | `admin` |
| `DELETE` | `/ambang-poin/{ambang_poin}` | `admin` |
| `GET` | `/santri/{santri}/poin` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `POST` | `/santri/{santri}/peringatan/tutup` | `kepala_pengasuhan` |
| `GET` | `/santri/{santri}/riwayat-disiplin` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/disiplin/perlu-pembinaan` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/wali/santri/{santri}/pelanggaran` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/pembinaan` | `wali`, anak sendiri; data dibatasi untuk privasi |
| `GET` | `/wali/santri/{santri}/poin` | `wali`, anak sendiri |

## FR-07 — Tagihan dan Pembayaran

| Method | Path | Role |
|---|---|---|
| `GET` | `/jenis-tagihan` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/jenis-tagihan/{jenis_tagihan}` | `bendahara`, `admin`, `pimpinan` |
| `POST` | `/jenis-tagihan` | `bendahara` |
| `PUT` | `/jenis-tagihan/{jenis_tagihan}` | `bendahara` |
| `DELETE` | `/jenis-tagihan/{jenis_tagihan}` | `bendahara` (menonaktifkan, bukan menghapus) |
| `GET` | `/tagihan` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/tagihan/{tagihan}` | `bendahara`, `admin`, `pimpinan` |
| `POST` | `/tagihan` | `bendahara` |
| `POST` | `/tagihan/massal` | `bendahara` |
| `PUT` | `/tagihan/{tagihan}` | `bendahara` |
| `POST` | `/tagihan/{tagihan}/batal` | `bendahara` |
| `POST` | `/tagihan/{tagihan}/pembayaran` | `bendahara` |
| `GET` | `/pembayaran/{pembayaran}` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/pembayaran/{pembayaran}/kuitansi` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/pembayaran/{pembayaran}/bukti` | `bendahara`, `admin`, `pimpinan` |
| `POST` | `/pembayaran/{pembayaran}/void` | `bendahara` |
| `GET` | `/tunggakan` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/wali/santri/{santri}/tagihan` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/pembayaran` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/tunggakan` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/pembayaran/{pembayaran}/kuitansi` | `wali`, pembayaran anak sendiri |
| `GET` | `/wali/santri/{santri}/pembayaran/{pembayaran}/bukti` | `wali`, pembayaran anak sendiri |
| `POST` | `/wali/santri/{santri}/tagihan/{tagihan}/qris` | `wali`, tagihan anak sendiri (demo) |
| `GET` | `/wali/santri/{santri}/qris/{qris}` | `wali`, anak sendiri |
| `POST` | `/wali/santri/{santri}/qris/{qris}/simulasi-bayar` | `wali`, anak sendiri (demo) |

QRIS saat ini hanya mendukung mode demo dan tidak memindahkan dana nyata. Untuk pembayaran dan transaksi keuangan, `Idempotency-Key` disarankan; detail penggunaan dan format berkas privat tersedia di [FR-07.http](./FR-07.http).

## FR-08 — Uang Saku

| Method | Path | Role |
|---|---|---|
| `GET` | `/uang-saku` | `bendahara`, `admin`, `pimpinan` |
| `GET` | `/uang-saku/saldo` | `bendahara`, `admin`, `pimpinan` |
| `POST` | `/uang-saku` | `bendahara` |
| `PATCH` | `/uang-saku/{uang_saku}` | `bendahara` |
| `POST` | `/uang-saku/{uang_saku}/void` | `bendahara` |
| `GET` | `/wali/santri/{santri}/uang-saku` | `wali`, anak sendiri |

Transaksi uang saku tidak dihapus; pembatalan memakai endpoint `void` dan wajib menyertakan alasan.

## FR-09 — Notifikasi

| Method | Path | Role |
|---|---|---|
| `GET` | `/notifikasi` | `admin`, `pimpinan`, `ustadz`, `bendahara`, `wali` |
| `GET` | `/notifikasi/unread-count` | `admin`, `pimpinan`, `ustadz`, `bendahara`, `wali` |
| `PATCH` | `/notifikasi/{notifikasi}/read` | `admin`, `pimpinan`, `ustadz`, `bendahara`, `wali`, notifikasi milik sendiri |
| `POST` | `/notifikasi/read-all` | `admin`, `pimpinan`, `ustadz`, `bendahara`, `wali` |
| `POST` | `/device-token` | `wali` |
| `DELETE` | `/device-token` | `wali` |

Web menggunakan endpoint notifikasi sesuai akun yang sedang login untuk role `admin`, `pimpinan`, `ustadz`, dan `bendahara`. Wali mengakses endpoint yang sama melalui aplikasi mobile. Semua operasi hanya menampilkan atau mengubah notifikasi milik akun aktif. Endpoint device-token tetap khusus aplikasi mobile wali. Logout pada FR-01 juga menghapus device token milik pengguna.

## FR-10 — Dashboard dan Ringkasan Santri

| Method | Path | Role |
|---|---|---|
| `GET` | `/dashboard` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `GET` | `/santri/{santri}/ringkasan` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `GET` | `/wali/santri` | `wali`, daftar anak sendiri |
| `GET` | `/wali/santri/{santri}` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/ringkasan` | `wali`, anak sendiri |

Bentuk kartu dashboard berbeda menurut role. Wali mengambil daftar anak melalui `/wali/santri`, lalu dapat membaca profil dan ringkasan tiap anak. Ringkasan santri menggabungkan data kehadiran, disiplin, perizinan, dan keuangan; varian wali hanya menampilkan data anak sendiri dan tidak menyertakan catatan pembinaan/nama petugas.

## FR-11 — Laporan dan Ekspor

| Method | Path | Role |
|---|---|---|
| `GET` | `/laporan` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz` |
| `GET` | `/laporan/{kode}` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz`, sesuai akses laporan |
| `GET` | `/laporan/{kode}/export` | `admin`, `pimpinan`, `kepala_pengasuhan`, `bendahara`, `ustadz`, sesuai akses laporan |
| `GET` | `/wali/santri/{santri}/ringkasan/export` | `wali`, anak sendiri |

Kode laporan yang tersedia adalah LP-01 sampai LP-08. Format ekspor yang didukung bergantung pada laporan; varian ekspor wali hanya untuk ringkasan anak sendiri dan menyembunyikan catatan pembinaan serta nama petugas. Ekspor dicatat pada audit log.

## FR-12 — Audit Log, Keamanan, dan Backup

| Method | Path | Role |
|---|---|---|
| `GET` | `/audit-log` | `admin`, `pimpinan` |
| `GET` | `/sistem/status-backup` | `admin`, `pimpinan` |
| `GET` | `/healthz` | Publik |

## FR-14 — Streak dan Lencana

| Method | Path | Role |
|---|---|---|
| `GET` | `/streak` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` (santri aktif sesuai cakupan) |
| `GET` | `/santri/{santri}/streak` | `admin`, `pimpinan`, `kepala_pengasuhan`, `ustadz` |
| `GET` | `/wali/santri/{santri}/streak` | `wali`, anak sendiri |

Konfigurasi kode kegiatan yang digunakan streak dilakukan melalui endpoint master `/jenis-kegiatan/{jenis_kegiatan}` (lihat FR-03).

## FR-15 — Rapor Mingguan

| Method | Path | Role |
|---|---|---|
| `GET` | `/rapor-mingguan` | `admin`, `ustadz` |
| `GET` | `/rapor-mingguan/{rapor}` | `admin`, `ustadz` |
| `GET` | `/rapor-mingguan/{rapor}/pdf` | `admin`, `ustadz` |
| `PUT` | `/rapor-mingguan/{rapor}/catatan` | `ustadz` |
| `POST` | `/rapor-mingguan/{rapor}/siap` | `ustadz` |
| `POST` | `/rapor-mingguan/{rapor}/kirim` | `ustadz` |
| `POST` | `/rapor-mingguan/{rapor}/kirim-ulang` | `ustadz` |
| `GET`, `PUT` | `/pengaturan/rapor` | `admin` |
| `GET` | `/pengaturan/sistem` | `admin`, `pimpinan` |
| `PUT` | `/pengaturan/sistem` | `admin` |
| `GET` | `/wali/santri/{santri}/rapor` | `wali`, anak sendiri |
| `GET` | `/wali/santri/{santri}/rapor/{rapor}` | `wali`, rapor anak sendiri |
| `GET` | `/wali/santri/{santri}/rapor/{rapor}/pdf` | `wali`, rapor anak sendiri |

