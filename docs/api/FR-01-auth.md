# FR-01 — Dokumentasi API Autentikasi

Dokumen ini menjelaskan endpoint autentikasi dan perubahan kata sandi berdasarkan implementasi `AuthController` pada API Monetra.

## Dasar

- Base URL: `http://localhost:8000/api/v1`
- Format body: JSON
- Header umum: `Accept: application/json`
- Autentikasi: `Authorization: Bearer <token>`
- Semua endpoint menggunakan `Authorization: Bearer <token>` kecuali login.

## Token

| Jenis token | Masa berlaku | Ability | Pemakaian |
|---|---:|---|---|
| Access token | 15 menit | `access` | Endpoint API biasa |
| Refresh token | 7 hari | `refresh` | `POST /auth/refresh` saja |

Access dan refresh token adalah pasangan token. Logout mencabut token access saat ini beserta refresh token pada sesi yang sama.

Jika akun dinonaktifkan, semua token ditolak. Jika `must_change_password=true`, endpoint biasa ditolak sampai kata sandi berhasil diubah. Endpoint berikut tetap dapat digunakan: login, change password, dan logout.

## Format Respons Gagal

```json
{
  "error": {
    "code": "UNAUTHENTICATED",
    "message": "Tidak terautentikasi.",
    "details": []
  }
}
```

Kode respons:

| HTTP | `error.code` | Arti |
|---:|---|---|
| 401 | `UNAUTHENTICATED` | Kredensial/token tidak valid |
| 403 | `FORBIDDEN` | Wajib ganti kata sandi atau role tidak berhak |
| 422 | `VALIDATION_ERROR` | Data request tidak valid |
| 429 | `RATE_LIMITED` | Terlalu banyak permintaan |

## 1. Login

```http
POST /api/v1/auth/login
```

Melakukan login menggunakan username atau email.

### Header

```http
Accept: application/json
Content-Type: application/json
```

### Request

```json
{
  "username": "admin",
  "password": "GantiPasswordAwal123"
}
```

| Field | Tipe | Wajib | Validasi |
|---|---|---:|---|
| `username` | string | Ya | Maksimum 255 karakter |
| `password` | string | Ya | Tidak boleh kosong |

`username` menerima username atau alamat email yang terdaftar.

### Respons Berhasil — `200 OK`

```json
{
  "data": {
    "access_token": "1|contoh-access-token",
    "refresh_token": "2|contoh-refresh-token",
    "expires_in": 900,
    "user": {
      "id": 1,
      "name": "Administrator",
      "username": "admin",
      "email": null,
      "phone": null,
      "role": "admin",
      "is_active": true,
      "must_change_password": true,
      "last_login_at": "2026-12-01T10:00:00+07:00",
      "created_at": "2026-12-01T09:00:00+07:00"
    }
  }
}
```

| Field | Tipe | Keterangan |
|---|---|---|
| `access_token` | string | Token untuk endpoint biasa selama 15 menit |
| `refresh_token` | string | Token untuk rotasi sesi selama 7 hari |
| `expires_in` | integer | Durasi access token dalam detik |
| `user` | object | Data pengguna login |

### Respons Kredensial Salah — `401 UNAUTHENTICATED`

```json
{
  "error": {
    "code": "UNAUTHENTICATED",
    "message": "Username atau password salah",
    "details": []
  }
}
```

Pesan ini digunakan baik untuk kombinasi username/password yang salah maupun akun yang tidak aktif.

Setelah lima percobaan login gagal berturut-turut, akun dikunci selama 15 menit. Login yang benar saat akun terkunci tetap ditolak dengan respons yang sama.

## 2. Refresh Token

```http
POST /api/v1/auth/refresh
```

Memvalidasi refresh token, mencabut refresh token lama, lalu membuat pasangan access dan refresh token baru.

### Header

```http
Authorization: Bearer <refresh-token>
Accept: application/json
```

### Request

Tidak memiliki body.

### Respons Berhasil — `200 OK`

```json
{
  "data": {
    "access_token": "3|contoh-access-token-baru",
    "refresh_token": "4|contoh-refresh-token-baru",
    "expires_in": 900,
    "user": {
      "id": 1,
      "name": "Administrator",
      "username": "admin",
      "email": null,
      "phone": null,
      "role": "admin",
      "is_active": true,
      "must_change_password": false,
      "last_login_at": "2026-12-01T10:00:00+07:00",
      "created_at": "2026-12-01T09:00:00+07:00"
    }
  }
}
```

Refresh token lama tidak dapat digunakan kembali setelah rotasi.

### Respons Token Tidak Valid — `401 UNAUTHENTICATED`

```json
{
  "error": {
    "code": "UNAUTHENTICATED",
    "message": "Tidak terautentikasi.",
    "details": []
  }
}
```

Respons ini berlaku untuk token kedaluwarsa, dicabut, sudah dirotasi, atau token yang memiliki ability selain `refresh`.

## 3. Logout

```http
POST /api/v1/auth/logout
```

Mencabut refresh token sesi yang cocok, access token saat ini, dan seluruh device token milik pengguna.

### Header

```http
Authorization: Bearer <access-token>
Accept: application/json
```

### Request

Tidak memiliki body.

### Respons Berhasil — `200 OK`

```json
{
  "data": {
    "message": "Berhasil keluar."
  }
}
```

## 4. Pengguna Saat Ini

```http
GET /api/v1/auth/me
```

Mengembalikan data pengguna dari access token yang sedang digunakan.

### Header

```http
Authorization: Bearer <access-token>
Accept: application/json
```

### Respons Berhasil — `200 OK`

```json
{
  "data": {
    "id": 1,
    "name": "Administrator",
    "username": "admin",
    "email": null,
    "phone": null,
    "role": "admin",
    "is_active": true,
    "must_change_password": false,
    "last_login_at": "2026-12-01T10:00:00+07:00",
    "created_at": "2026-12-01T09:00:00+07:00"
  }
}
```

### Respons Token Tidak Valid — `401 UNAUTHENTICATED`

```json
{
  "error": {
    "code": "UNAUTHENTICATED",
    "message": "Tidak terautentikasi.",
    "details": []
  }
}
```

### Respons Wajib Ganti Kata Sandi — `403 FORBIDDEN`

```json
{
  "error": {
    "code": "FORBIDDEN",
    "message": "Anda harus mengubah kata sandi sebelum melanjutkan.",
    "details": []
  }
}
```

## 5. Ganti Kata Sandi

```http
PUT /api/v1/auth/password
```

Mengganti kata sandi pengguna saat ini. Endpoint ini tetap dapat diakses oleh pengguna yang memiliki `must_change_password=true`.

### Header

```http
Authorization: Bearer <access-token>
Accept: application/json
Content-Type: application/json
```

### Request

```json
{
  "current_password": "PasswordLama123",
  "password": "PasswordBaru456",
  "password_confirmation": "PasswordBaru456"
}
```

| Field | Tipe | Wajib | Validasi |
|---|---|---:|---|
| `current_password` | string | Ya | Harus sama dengan kata sandi saat ini |
| `password` | string | Ya | Minimum 8 karakter, mengandung huruf dan angka, cocok dengan `password_confirmation` |
| `password_confirmation` | string | Ya | Harus sama dengan `password` |

### Respons Berhasil — `200 OK`

```json
{
  "data": {
    "message": "Kata sandi berhasil diubah."
  }
}
```

Setelah kata sandi berhasil diubah, `must_change_password` menjadi `false` dan status kunci serta jumlah percobaan gagal direset.

### Respons Kata Sandi Saat Ini Salah — `422 VALIDATION_ERROR`

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      {
        "field": "current_password",
        "message": "Kata sandi saat ini tidak sesuai."
      }
    ]
  }
}
```

Pesan detail dapat berasal dari terjemahan Laravel dan disampaikan dalam bahasa Indonesia.

### Respons Kata Sandi Lemah — `422 VALIDATION_ERROR`

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      {
        "field": "password",
        "message": "kata sandi harus mengandung setidaknya satu angka."
      }
    ]
  }
}
```
