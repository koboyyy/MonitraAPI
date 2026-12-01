# 03 — Konvensi API

## Antarmuka
Hanya REST API, prefix `/api/v1`, JSON, auth `Authorization: Bearer <token>` (Laravel Sanctum) untuk **semua role**; rute API stateless (tanpa sesi cookie/CSRF). CORS dibatasi ke origin yang diizinkan lewat `.env` (`CORS_ORIGINS`). Klien web/mobile kelak memakai kontrak ini apa adanya.

## Dokumentasi
Setiap FR menghasilkan `docs/api/FR-xx.http` (REST Client/Postman-compatible): contoh request + respons sukses + 1 contoh error tiap endpoint.

## Auth
`POST /api/v1/auth/login` → `{data:{access_token, refresh_token, expires_in, user}}`. Access token berlaku 15 menit (ability `access`); refresh token 7 hari (ability `refresh`, hanya valid untuk `POST /api/v1/auth/refresh`, **dirotasi** setiap dipakai). Logout mencabut kedua token. Token ditolak bila `users.is_active=false`.

## Format respons
Sukses: `{ "data": {…}|[…], "meta": { "page":1, "per_page":20, "total":134 } }`
Gagal: `{ "error": { "code": "VALIDATION_ERROR", "message": "Pesan Bahasa Indonesia", "details": [{"field":"nominal","message":"Harus > 0"}] } }`

| HTTP | code |
|---|---|
| 400 | BAD_REQUEST |
| 401 | UNAUTHENTICATED |
| 403 | FORBIDDEN |
| 404 | NOT_FOUND (termasuk data milik wali lain) |
| 409 | CONFLICT (duplikat, transisi status tidak valid) |
| 422 | VALIDATION_ERROR |
| 429 | RATE_LIMITED |
| 500 | INTERNAL_ERROR (tanpa detail internal) |

## Konvensi
- Paginasi `?page=1&per_page=20` (maks 100); filter `?q=`, `?santri_id=`, `?dari=YYYY-MM-DD&sampai=YYYY-MM-DD`, `?status=`; urut `?sort=-tanggal`.
- JSON `snake_case`; tanggal `YYYY-MM-DD`; waktu ISO-8601 `+07:00`; uang integer.
- Endpoint wali: `/api/v1/wali/santri` (daftar anak), `/api/v1/wali/santri/:id/<sumber>`; selalu validasi kepemilikan.
- POST pembayaran/uang saku menerima header `Idempotency-Key` (middleware + tabel `idempotency_keys`; permintaan ulang mengembalikan respons semula). Header opsional; tanpa header permintaan tetap diproses, tetapi klien sebaiknya selalu mengirim kunci unik per operasi.
- Rate limit (`RateLimiter` Laravel): login 10/menit/IP; API umum 120/menit/user.
- Upload: jpg/png/pdf ≤ 2 MB, nama file acak, simpan di disk `local` (private, bukan `public`).
- Ekspor: `GET …/export?format=pdf|xlsx` → tercatat di audit log.
