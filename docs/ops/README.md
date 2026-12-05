# Operasi Produksi

## Environment

- Salin `.env.example` ke `.env` dan set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `DB_CONNECTION=sqlite`, `CORS_ORIGINS` (tanpa wildcard), `FIREBASE_CREDENTIALS`, `QUEUE_CONNECTION=database`, dan `BCRYPT_ROUNDS=12`.
- Jangan menaruh kredensial Firebase atau password produksi dalam Git.
- Set zona waktu aplikasi ke `Asia/Jakarta`.

## Scheduler dan queue

Tambahkan cron satu baris berikut pada pengguna aplikasi:

```cron
* * * * * cd /var/www/monetra-api && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler memanggil backup harian pukul 02:00, notifikasi jatuh tempo pukul 07:00, dan pekerja terjadwal lainnya.

```bash
php artisan queue:work --queue=default --tries=3 --sleep=1
```

Pastikan queue worker diawasi oleh supervisor dan menggunakan database queue.

## SQLite dan berkas privat

- Aktifkan WAL dan pastikan direktori `database/` serta `storage/app/` dapat ditulis aplikasi dan dapat dibaca proses backup.
- Simpan unggahan di `storage/app`; jangan buat path tersebut dapat dilayani web.
- Aktifkan HTTPS dan redirect HTTP ke HTTPS.

## Backup dan restore

Backup manual:

```bash
php artisan db:backup
```

Backup dibuat di `storage/app/backups`, berisi database, unggahan privat, dan `manifest.json`. Retensi 14 hari dengan minimum 3 backup terbaru tetap disimpan.

Restore ke database target sementara:

```bash
php artisan db:restore /path/backup.zip --target=/tmp/database-restore.sqlite
```

Ganti database aktif hanya setelah verifikasi berhasil. Restore production memerlukan `--force`:

```bash
php artisan db:restore /path/backup.zip --force
```

## Checklist go-live

- Jalankan migrasi dan tes penuh.
- Pastikan `composer audit` bersih atau temuan ditindaklanjuti.
- Uji restore paling lambat sebelum UAT.
- Pastikan scheduler dan queue worker aktif.
- Verifikasi `/healthz` dan status backup melalui akun admin/pimpinan.
- Matikan debug, aktifkan HTTPS/HSTS, dan batasi CORS.
