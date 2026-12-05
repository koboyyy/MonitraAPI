# PROMPT.md — Template prompt per fitur

Salin, ganti `{NN}`, kirim ke agen (satu FR per sesi):

```
Kerjakan FR-{NN} sesuai features/FR-{NN}-*.md. API saja.
Baca: CLAUDE.md, STATUS.md, file FR itu. Dokumen lain hanya bila FR menunjuknya.
Prasyarat di STATUS.md belum [x] -> berhenti dan laporkan.
Ikuti "Protokol agen" di CLAUDE.md. Selesai: suite penuh sekali, perbarui STATUS.md.
```

## Urutan pengerjaan
FR-01 → FR-02 → FR-09 (inti) → FR-07 → FR-08 → FR-03 → FR-05 → FR-04 → FR-06 → FR-10 → FR-11 → FR-12 (+ sisa FR-09, E2E) → FR-14 → FR-15.
Catatan: FR-09 inti = tabel `notifikasi`, `NotifyService`, endpoint wali, `PushProvider` noop (tanpa FCM/job).
Catatan FR-04 mengandalkan FR-03 (jenis_kegiatan) dan FR-05 (`izinDisetujuiPada`).

## Pengerjaan khusus
- FR-05 dengan kode lama sudah ada: tambahkan kalimat "Ini refaktor + migrasi data (lihat bagian Konversi data lama)".
- FR-09 tahap inti: tambahkan "Kerjakan HANYA tahap inti: tabel, NotifyService, endpoint wali, PushProvider noop. Bagian FCM/retry/job ada di FR-12."
- FR-11 dan FR-10: tambahkan "Jangan membuat rumus baru; tambahkan agregat yang kurang ke service asal."
