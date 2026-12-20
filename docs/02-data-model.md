# 02 — Data Model

Konvensi (Laravel + SQLite sementara): PK `id` (bigIncrements), `created_at`/`updated_at` (timestamps) di semua tabel; uang = integer (rupiah); enum = string + PHP Enum (bukan tipe enum DB); JSON = kolom `json` dengan cast `array`; zona waktu aplikasi `Asia/Jakarta`. Migrasi harus portabel ke MySQL (lihat CLAUDE.md).

```mermaid
erDiagram
  users ||--o| wali : has
  users ||--o| ustadz : has
  wali ||--o{ santri : "wali dari"
  kelas ||--o{ santri : berisi
  asrama ||--o{ santri : menampung
  santri ||--o{ kehadiran : ""
  santri ||--o{ aktivitas : ""
  santri ||--o{ perizinan : ""
  santri ||--o{ pelanggaran : ""
  pelanggaran ||--o{ pembinaan : ditindak
  santri ||--o{ tagihan : ""
  tagihan ||--o{ pembayaran : dibayar
  santri ||--o{ uang_saku_transaksi : ""
  jenis_kegiatan ||--o{ kehadiran : ""
  jenis_kegiatan ||--o{ aktivitas : ""
  jenis_pelanggaran ||--o{ pelanggaran : ""
  jenis_tagihan ||--o{ tagihan : ""
  users ||--o{ notifikasi : menerima
  users ||--o{ device_token : ""
  users ||--o{ audit_log : ""
  perizinan |o--o{ kehadiran : "menghasilkan"
  santri ||--o| streak_santri : "streak"
  santri ||--o{ lencana_santri : "lencana"
  santri ||--o{ rapor_mingguan : "rapor"
```

## Tabel
**users** (ubah migrasi bawaan Laravel): name, username (unique), email (unique, null), phone, password_hash, role, is_active, must_change_password, failed_login_count, locked_until, last_login_at
**wali**: user_id (unique FK), nama, no_hp, alamat, pekerjaan
**wali_accounts** (FR-16): wali_id, user_id (unique FK), timestamps — akun tambahan untuk profil wali; tidak mengubah akun utama di `walis.user_id`
**ustadz**: user_id (unique FK), nama, no_hp, jabatan
**ustadz_kelas**: ustadz_id, kelas_id (binaan; M:N)
**kelas**: nama (unique), tingkat
**asrama**: nama (unique), kapasitas, musyrif_id (FK ustadz, null)
**santri**: nis (unique), nama, jenis_kelamin (L|P), tempat_lahir, tgl_lahir, alamat, kelas_id, asrama_id, wali_id, tgl_masuk, status (aktif|lulus|keluar), foto_path (null)

**jenis_kegiatan**: nama, kategori (ibadah|belajar|tahfidz|piket|ekskul|lainnya), hari (set 0-6), jam_mulai, jam_selesai, wajib (bool), is_active, kode_sistem (null, unik; 'subuh_berjamaah')
**kehadiran**: santri_id, jenis_kegiatan_id, tanggal, status (hadir|terlambat|izin|sakit|alpa), menit_terlambat (default 0), catatan, dicatat_oleh — unique(santri_id, jenis_kegiatan_id, tanggal), perizinan_id (FK null; terisi = baris terkunci otomatis dari izin)
**aktivitas**: santri_id, jenis_kegiatan_id, tanggal, ringkasan, detail (JSON; tahfidz: surah, ayat_awal, ayat_akhir, nilai), dicatat_oleh

**perizinan**: santri_id, jenis (keluar|pulang|sakit), alasan, mulai_pada, selesai_pada (datetime), status (menunggu|disetujui|ditolak|dibatalkan), realisasi (belum_berangkat|sedang_izin|kembali|terlambat_kembali; null bila bukan disetujui), tgl_berangkat_aktual, tgl_kembali_aktual, lampiran_path, diajukan_oleh, diputuskan_oleh, diputuskan_pada, catatan_keputusan, dibatalkan_oleh, dibatalkan_pada, alasan_pembatalan

**jenis_pelanggaran**: nama, kategori (ringan|sedang|berat), poin, is_active
**pelanggaran**: santri_id, jenis_pelanggaran_id, tanggal, deskripsi, poin (salinan saat dicatat), dicatat_oleh
**ambang_poin**: poin_min, tindakan_disarankan, urutan
**pembinaan**: santri_id, pelanggaran_id (null), jenis (teguran|peringatan|konseling|panggilan_wali|skorsing|lainnya), tanggal, catatan, petugas_id, status (direncanakan|selesai)
**penutupan_peringatan**: santri_id, tahun_ajaran, poin_snapshot, ambang_poin_id, poin_min_snapshot, tindakan_snapshot, ditutup_oleh, ditutup_pada — unique(santri_id, tahun_ajaran); keberadaan record menandai status `ditutup` selama poin dan seluruh snapshot ambang masih sesuai

**jenis_tagihan**: nama, nominal_default, periodik (bool), is_active
**tagihan**: santri_id, jenis_tagihan_id, periode (CHAR(7) `YYYY-MM`, null), nominal, jatuh_tempo, status (belum|sebagian|lunas|dibatalkan), keterangan, dibuat_oleh — unique(santri_id, jenis_tagihan_id, periode) bila periodik
**pembayaran**: tagihan_id, no_kuitansi (unique, `KW/YYYYMM/0001`), tgl_bayar, jumlah, metode (tunai|transfer), bukti_path (null), dicatat_oleh, is_void, void_reason, void_by, void_at
**pembayaran_qris**: tagihan_id, santri_id, user_id, reference (unik), jumlah, status (pending|paid|expired|failed), qr_payload, expires_at, paid_at (null), pembayaran_id (null, unik)
**uang_saku_transaksi**: santri_id, tipe (setor|tarik), jumlah, saldo_setelah, tanggal, keterangan, dicatat_oleh, is_void, void_reason

**notifikasi**: user_id (wali), tipe, judul, isi, ref_type, ref_id, is_read, read_at, push_status (pending|sent|failed|skipped)
**device_token**: user_id, token (unique), platform (android)
**personal_access_tokens**: tabel bawaan Laravel Sanctum (access token ability `access`, refresh token ability `refresh`, `expires_at`); dipakai FR-01.
**idempotency_keys**: user_id, key, endpoint, response_status, response_body, created_at — unique(user_id, key, endpoint); dipakai FR-07/FR-08.
**audit_log**: user_id (null=sistem), aksi (create|update|delete|void|login|login_gagal|export|approve), entitas, entitas_id, sebelum (JSON), sesudah (JSON), ip, user_agent

**streak_santri** (FR-14): santri_id (unik), streak_sekarang, streak_terpanjang, tanggal_mulai_streak, terakhir_terpenuhi, status (belum_dikonfigurasi|belum_mulai|aktif|beku|putus), dihitung_sampai
**lencana_santri** (FR-14): santri_id, ambang (7|14|30|60|100), diraih_pada — unique(santri_id, ambang)
**rapor_mingguan** (FR-15): santri_id, periode_mulai, periode_selesai, dijadwalkan_pada, status (draf|siap_kirim|terkirim), catatan_ustadz (≤300), catatan_oleh, data (json snapshot), versi_skema, dikirim_pada, dikirim_oleh (null=sistem), notifikasi_id — unique(santri_id, periode_selesai)
**pengaturan** (FR-15): kunci (unik), nilai (json), diubah_oleh

## Aturan turunan
- `tagihan.status`: lunas bila Σ pembayaran non-void ≥ nominal; sebagian bila 0 < Σ < nominal; selain itu belum.
- Tunggakan = tagihan `belum|sebagian` dengan `jatuh_tempo < hari ini`; sisa = nominal − Σ pembayaran non-void.
- Total poin santri = Σ `pelanggaran.poin` (periode: lihat D-05).
- Saldo uang saku = `saldo_setelah` transaksi non-void terakhir; tidak boleh < 0.
- Nomor kuitansi: dibuat dalam transaksi (ambil nomor terakhir bulan itu + 1), `unique(no_kuitansi)`, retry bila bentrok.
- Indeks wajib: `santri(wali_id)`, `kehadiran(santri_id, tanggal)`, `tagihan(santri_id, status)`, `notifikasi(user_id, is_read)`.
