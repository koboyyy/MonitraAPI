# FR-04 — Kehadiran & Keterlambatan
Fase: API saja · Prioritas: Must · Iterasi 2 · Aktor: ustadz, kepala_pengasuhan (CRU); pimpinan/admin (R); wali (R own) · Rujukan: docs/02 (kehadiran)

## Requirements
- 04.1 Presensi per kegiatan & tanggal: status hadir | terlambat | izin | sakit | alpa; terlambat menyimpan `menit_terlambat`.
- 04.2 Input massal: `GET /kehadiran/form?kegiatan_id=&tanggal=` mengembalikan daftar santri dengan status default `hadir` (dan `izin` otomatis); `POST /kehadiran/bulk` menyimpan seluruhnya.
- 04.3 Santri berstatus perizinan aktif (`sedang_izin`, FR-05) otomatis ditandai `izin` pada kegiatan di rentang izin (dapat diubah manual).
- 04.4 Satu catatan per (santri, kegiatan, tanggal); input ulang = ubah catatan yang ada.
- 04.5 Rekap kehadiran per santri/kelas/periode: jumlah per status & persentase hadir.
- 04.6 `alpa` pada kegiatan `wajib` memicu notifikasi ke wali (FR-09).
- 04.7 Endpoint wali: rekap bulanan + daftar harian anaknya.

## Endpoint
`GET /api/v1/kehadiran/form`, `GET/POST /api/v1/kehadiran`, `POST /kehadiran/bulk`, `PUT /kehadiran/:id`, `GET /kehadiran/rekap?kelas_id=&dari=&sampai=`; `GET /api/v1/wali/santri/:id/kehadiran?bulan=YYYY-MM`.

## Acceptance Criteria
- AC-04.1 Unik (santri, kegiatan, tanggal): input kedua mengubah, bukan menggandakan.
- AC-04.2 Status `terlambat` tanpa `menit_terlambat` > 0 → 422.
- AC-04.3 Santri dengan izin aktif menghasilkan baris `izin` otomatis pada form input.
- AC-04.4 Menyimpan `alpa` pada kegiatan wajib membuat 1 notifikasi untuk wali santri tersebut.
- AC-04.5 Persentase hadir = (hadir + terlambat) / total sesi dicatat; diuji dengan dataset tetap.
- AC-04.6 Rekap per kelas 1 bulan (≥ 30 santri × 5 kegiatan × 30 hari) < 1 s.
- AC-04.7 Wali tidak dapat membaca kehadiran santri lain (404).
