# FR-10 — Dashboard Monitoring (Endpoint Data)
Fase: API saja · Prioritas: Must · Iterasi 4 · Aktor: semua role · Rujukan: FR-03…FR-08

## Data per role (hanya sesuai wewenang)
| Role | Kartu/ringkasan |
|---|---|
| pimpinan, admin | santri aktif; % hadir hari ini; pelanggaran bulan ini; izin aktif & terlambat kembali; total tunggakan; penerimaan bulan ini; santri "perlu pembinaan" |
| kepala_pengasuhan | izin menunggu (`perizinan_menunggu`); izin aktif (disetujui + sedang_izin); pelanggaran terbaru; perlu pembinaan |
| bendahara | tagihan jatuh tempo ≤ 7 hari; tunggakan; penerimaan hari ini/bulan ini; saldo uang saku total |
| ustadz | perizinan_menunggu (santri binaan); kegiatan hari ini; kehadiran belum diisi; santri binaan dengan alpa berulang |
Deret data untuk grafik: tren kehadiran 30 hari, penerimaan per bulan (6 bulan), pelanggaran per kategori (dikembalikan sebagai array `{label, nilai}`).

## Data untuk wali
- Daftar anak (bila >1 santri) lewat `GET /api/v1/wali/santri`.
- Ringkasan per anak: % hadir 30 hari, total poin pelanggaran, izin aktif, jumlah & total tagihan belum lunas, saldo uang saku, 3 notifikasi terbaru.

## Endpoint
`GET /api/v1/dashboard` (menyesuaikan role); `GET /api/v1/wali/santri/:id/ringkasan`.

## Acceptance Criteria
- AC-10.1 Dashboard tiap role hanya memuat angka sesuai wewenang (bendahara tidak melihat data pelanggaran detail, dst.).
- AC-10.2 Angka dashboard identik dengan hasil laporan FR-11 untuk periode sama (uji konsistensi).
- AC-10.3 Respons `GET /dashboard` p95 < 800 ms pada dataset NFR-01 (gunakan agregasi SQL, bukan loop aplikasi).
- AC-10.4 Wali dengan 2 anak: ringkasan tiap anak terpisah; data tidak tercampur.
- AC-10.5 Ringkasan wali anak lain → 404.
- AC-10.6 Belum ada data → respons 200 dengan nilai 0/array kosong, bukan error.
