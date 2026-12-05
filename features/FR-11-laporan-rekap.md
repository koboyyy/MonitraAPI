# FR-11 — Laporan & Rekapitulasi (Export/Print)
Fase: API saja · Prioritas: Must · Iterasi 4 · Aktor: role sesuai matriks · Rujukan: FR-03…FR-08

## Laporan
| Kode | Laporan | Parameter | Role |
|---|---|---|---|
| LP-01 | Rekap kehadiran | periode, kelas/asrama/santri, kegiatan | pimpinan, admin, kepala, ustadz |
| LP-02 | Rekap aktivitas/tahfidz | periode, kelas/santri | pimpinan, admin, ustadz |
| LP-03 | Rekap perizinan (kolom: nis, nama, jenis, mulai_pada, selesai_pada, diajukan_oleh, status, realisasi, terlambat_menit) | periode (mulai_pada), status, jenis, kelas | pimpinan, admin, kepala_pengasuhan |
| LP-04 | Rekap pelanggaran & pembinaan | periode, kategori, kelas | pimpinan, admin, kepala |
| LP-05 | Penerimaan (harian/bulanan) | periode, jenis tagihan, metode | pimpinan, admin, bendahara |
| LP-06 | Tunggakan | kelas, periode, jenis | pimpinan, admin, bendahara |
| LP-07 | Mutasi uang saku | periode, kelas/santri | pimpinan, admin, bendahara |
| LP-08 | Ringkasan perkembangan santri (1 halaman: kehadiran, poin, izin, keuangan) | santri, periode | pimpinan, admin, kepala; wali (anak sendiri, Could) |

## Requirements
- 11.1 Setiap laporan: respons JSON (baris + total) dan ekspor **PDF** serta **XLSX**. `[DITUNDA]` tampilan web & cetak (CSS print).
- 11.2 Filter periode wajib; default bulan berjalan.
- 11.3 Kop laporan: nama pondok, judul, periode, tanggal cetak, dicetak oleh (D-10).
- 11.4 Ekspor diproses < 10 s untuk 5.000 baris; lebih besar → dibatasi/di-chunk dengan pesan.
- 11.5 Ekspor tercatat di audit_log (siapa, laporan, parameter).

## Endpoint
`GET /api/v1/laporan/:kode?…` (JSON), `GET /api/v1/laporan/:kode/export?format=pdf|xlsx`; wali: `GET /api/v1/wali/santri/:id/ringkasan/export` (Could).

## Acceptance Criteria
- AC-11.1 Total di tiap laporan = hitungan manual dataset uji (kehadiran, penerimaan, tunggakan, saldo).
- AC-11.2 Role di luar kolom Role → 403.
- AC-11.3 PDF dan XLSX valid & dapat dibuka; kolom, total, dan kop benar.
- AC-11.4 Periode tanpa data menghasilkan laporan kosong yang valid (bukan error).
- AC-11.5 Ekspor menghasilkan entri audit_log.
- AC-11.6 Pembayaran/uang saku void tidak dihitung pada total LP-05/LP-07.
