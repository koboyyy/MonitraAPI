# FR-09 — Notifikasi ke Wali
> Dikerjakan 2 tahap: INTI (tabel, NotifyService, endpoint wali, PushProvider noop) di iterasi 1; sisa (FCM, retry, job jatuh tempo: AC-09.2, 09.3, 09.6) di FR-12.
Fase: API saja · Prioritas: Must · Iterasi 4 · Aktor: sistem → wali · Rujukan: docs/02 (notifikasi, device_token)

## Requirements
- 09.1 Kanal: push FCM + daftar in-app. Tanpa kanal eksternal lain (D-03).
- 09.2 Pemicu (event → notifikasi ke wali santri terkait):
  | Event | Sumber |
  |---|---|
  | alpa pada kegiatan wajib | FR-04 |
  | perizinan: diajukan (hanya bila dicatat pengurus)/disetujui/ditolak/berangkat/kembali/terlambat kembali/dibatalkan | FR-05 |
  | rapor mingguan terkirim | FR-15 |
  | pelanggaran dicatat; pembinaan dibuat | FR-06 |
  | tagihan baru; pembayaran diterima/void | FR-07 |
  | jatuh tempo H-3 dan lewat tempo (job harian 07:00 WIB) | FR-07 |
  | transaksi uang saku | FR-08 |
- 09.3 Klien mobile kelak mendaftarkan token perangkat via API setelah login; token dihapus saat logout.
- 09.4 Daftar notifikasi (terbaru di atas), jumlah belum dibaca, tandai dibaca/semua dibaca.
- 09.5 Kegagalan push tidak menggagalkan transaksi bisnis; `push_status=failed` dicoba ulang maks 3× (backoff).
- 09.6 Dedup: event identik (ref_type+ref_id+tipe) tidak membuat notifikasi ganda.

## Endpoint
`POST/DELETE /api/v1/device-token`; `GET /api/v1/notifikasi`, `GET /notifikasi/unread-count`, `PATCH /notifikasi/:id/read`, `POST /notifikasi/read-all` (hanya wali, milik sendiri).
Job: command `tagihan:notifikasi-jatuh-tempo` dijadwalkan harian 07:00 WIB di `routes/console.php`; pengiriman push lewat Queue (driver `database`).

## Acceptance Criteria
- AC-09.1 Tiap event pada tabel menghasilkan tepat 1 notifikasi untuk wali santri terkait (bukan wali lain).
- AC-09.2 Push gagal → transaksi bisnis tetap sukses; retry dijadwalkan.
- AC-09.3 Job jatuh tempo membuat notifikasi H-3 dan lewat tempo sekali per tagihan per tahap.
- AC-09.4 Wali hanya membaca/menandai notifikasi miliknya (milik orang lain → 404).
- AC-09.5 Unread count akurat setelah mark-read dan read-all.
- AC-09.6 Logout menghapus device token; push berikutnya tidak dikirim ke perangkat itu.
