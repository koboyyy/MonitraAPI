# FR-06 — Pelanggaran, Poin & Pembinaan
Fase: API saja · Prioritas: Must · Iterasi 2 · Aktor: ustadz (CR), kepala_pengasuhan (CRUD), pimpinan/admin (R), wali (R own) · Rujukan: docs/02 (pelanggaran, pembinaan, ambang_poin)

## Requirements
- 06.1 Master jenis pelanggaran (nama, kategori ringan/sedang/berat, poin) dikelola kepala_pengasuhan.
- 06.2 Pencatatan pelanggaran: santri, jenis, tanggal, deskripsi; poin disalin dari master saat dicatat (perubahan master tidak mengubah riwayat).
- 06.3 Total poin per santri (periode sesuai D-05) ditampilkan di profil & dashboard.
- 06.4 Konfigurasi `ambang_poin`: saat total poin melewati ambang, sistem menandai santri "perlu pembinaan" dengan tindakan yang disarankan (admin mengatur; tanpa nilai bawaan). Status peringatan dapat ditutup terpisah tanpa mengubah poin; perubahan total poin atau ambang mengaktifkannya kembali.
- 06.5 Pembinaan: teguran/peringatan/konseling/panggilan wali/skorsing/lainnya; terkait pelanggaran (opsional); status direncanakan → selesai; catatan petugas.
- 06.6 Riwayat disiplin per santri (pelanggaran + pembinaan) berurutan waktu.
- 06.7 Wali melihat pelanggaran, total poin, dan pembinaan anaknya; pencatatan baru memicu notifikasi.

## Endpoint
`/api/v1/jenis-pelanggaran` (CRUD), `/api/v1/pelanggaran` (GET, POST, PUT, DELETE kepala), `/api/v1/pembinaan` (CRUD), `/api/v1/ambang-poin` (admin); `GET /api/v1/santri/:id/poin`, `POST /api/v1/santri/:id/peringatan/tutup` (kepala_pengasuhan); wali: `/api/v1/wali/santri/:id/pelanggaran|pembinaan`.

## Acceptance Criteria
- AC-06.1 Mengubah poin di master tidak mengubah poin pelanggaran lama.
- AC-06.2 Total poin = Σ poin pelanggaran dalam periode; diuji dengan dataset tetap.
- AC-06.3 Melewati ambang → santri muncul di daftar "perlu pembinaan" dengan tindakan disarankan.
- AC-06.4 Ustadz hanya dapat mencatat untuk santri binaannya, tidak dapat menghapus (403).
- AC-06.5 Menghapus pelanggaran yang sudah punya pembinaan → 409.
- AC-06.6 Pelanggaran baru → 1 notifikasi ke wali; tercatat di audit_log.
- AC-06.7 Wali santri lain → 404.
- AC-06.8 Kepala pengasuhan dapat menutup status peringatan tanpa mengubah poin; perubahan poin atau ambang mengaktifkan kembali statusnya.
