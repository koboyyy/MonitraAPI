# FR-01 — Autentikasi, Pengguna & Hak Akses
Fase: API saja · Prioritas: Must · Iterasi 1 · Aktor: semua · Rujukan: docs/01, docs/02 (users)

## Requirements
- 01.1 Login username/email + password. Laravel Sanctum: access token 15 mnt (ability `access`) + refresh token 7 hari (ability `refresh`, dirotasi setiap dipakai, dicabut saat logout).
- 01.2 Admin CRUD pengguna non-wali. Akun wali dibuat otomatis oleh FR-02 dengan password awal acak, `must_change_password=true`; admin juga dapat mereset password akun wali.
- 01.3 Role: admin, pimpinan, kepala_pengasuhan, bendahara, ustadz, wali. Penegakan lewat middleware `requireRole(...)` sesuai matriks docs/01.
- 01.4 Pengguna dapat ganti password; admin dapat reset password.
- 01.5 Nonaktifkan pengguna → tidak bisa login dan token yang ada ditolak.
- 01.6 Kunci akun 15 menit setelah 5 login gagal berturut-turut.
- 01.7 `[DITUNDA]` Pembatasan wali hanya login di mobile / pengurus hanya di web — menunggu frontend.

## Endpoint
| Method | Path | Role |
|---|---|---|
| POST | /api/v1/auth/login, /refresh, /logout | publik / login |
| GET | /api/v1/auth/me | semua |
| PUT | /api/v1/auth/password | semua |
| GET/POST/PUT | /api/v1/users, /users/:id | admin (GET: +pimpinan) |
| POST | /api/v1/users/:id/reset-password | admin |
| PATCH | /api/v1/users/:id/status | admin |

## Aturan
Semua role login lewat endpoint yang sama. Password min. 8 karakter (huruf+angka). Username unik. Pesan login gagal generik ("Username atau password salah"). Admin tidak bisa menonaktifkan dirinya sendiri.

## Acceptance Criteria
- AC-01.1 Kredensial benar → token dibuat; salah → 401 generik.
- AC-01.2 5 gagal berturut-turut → akun terkunci 15 menit; login benar saat terkunci tetap ditolak.
- AC-01.3 Pengguna `is_active=false` tidak dapat login; access token lama → 401.
- AC-01.4 `must_change_password=true` → semua endpoint selain ganti-password/logout ditolak sampai password diganti.
- AC-01.5 Setiap role ditolak (403) pada endpoint di luar matriks (uji minimal 1 deny per role).
- AC-01.6 `[DITUNDA]` (menunggu frontend web).
- AC-01.7 Refresh token kedaluwarsa/dicabut/sudah dirotasi → 401; access token tidak dapat dipakai di `/auth/refresh` dan sebaliknya.
- AC-01.8 Login, login gagal, reset password, perubahan status tercatat di audit_log.
