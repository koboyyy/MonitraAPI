# FR-03 — Aktivitas Harian
Fase: API saja · Prioritas: Must · Iterasi 2 · Aktor: ustadz (CRU), admin/kepala/pimpinan (R), wali (R own) · Rujukan: docs/02 (jenis_kegiatan, aktivitas)

## Requirements
- 03.1 Master jenis kegiatan (ibadah berjamaah, belajar, halaqah/tahfidz, piket, ekskul, lainnya) dengan hari, jam, wajib/tidak. Dikelola admin.
- 03.2 Ustadz mencatat aktivitas santri: tanggal, jenis kegiatan, ringkasan/catatan, detail terstruktur (tahfidz: surah, ayat awal–akhir, nilai).
- 03.3 Input massal per kelas/halaqah: pilih kegiatan + tanggal → daftar santri → isi catatan/nilai.
- 03.4 Riwayat aktivitas per santri, filter tanggal & kategori.
- 03.5 Endpoint wali mengembalikan linimasa aktivitas anaknya, terbaru di atas.
- 03.6 Ubah/koreksi hanya oleh pencatat atau kepala_pengasuhan maksimal 7 hari setelah tanggal kegiatan; setelah itu hanya admin.

## Endpoint
`/api/v1/jenis-kegiatan` (CRUD admin); `/api/v1/aktivitas` (GET, POST, PUT, bulk: `POST /aktivitas/bulk`); `GET /api/v1/wali/santri/:id/aktivitas`.

## Acceptance Criteria
- AC-03.1 Ustadz hanya dapat mencatat untuk santri binaannya (di luar itu 403).
- AC-03.2 Input bulk 30 santri dalam satu request tersimpan atomik (gagal satu = rollback semua).
- AC-03.3 Detail tahfidz tervalidasi (ayat_awal ≤ ayat_akhir; nilai 0–100).
- AC-03.4 Wali hanya melihat aktivitas anaknya; santri wali lain → 404.
- AC-03.5 Koreksi setelah 7 hari oleh ustadz → 403; oleh admin → berhasil + audit.
- AC-03.6 Kegiatan non-aktif tidak muncul di form input tetapi riwayat lama tetap tampil.
