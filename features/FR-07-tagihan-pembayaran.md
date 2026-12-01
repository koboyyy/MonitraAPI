# FR-07 — Tagihan & Pembayaran
Fase: API saja · Prioritas: Must · Iterasi 3 · Aktor: bendahara (CRU, void), admin/pimpinan (R), wali (R own) · Rujukan: docs/02 (jenis_tagihan, tagihan, pembayaran)

## Requirements
- 07.1 Master jenis tagihan (SPP, daftar ulang, seragam, kegiatan, dll): nominal default, periodik atau sekali.
- 07.2 Buat tagihan satuan atau **massal** (per kelas/seluruh santri aktif, per periode `YYYY-MM`, jatuh tempo). Tagihan periodik duplikat (santri+jenis+periode) dilewati dan dilaporkan.
- 07.3 Nominal dapat di-override per tagihan (keringanan) dengan keterangan.
- 07.4 Catat pembayaran: tgl_bayar, jumlah, metode (tunai/transfer), bukti (opsional). Cicilan diizinkan (D-07); jumlah ≤ sisa tagihan.
- 07.5 Kuitansi otomatis bernomor unik `KW/YYYYMM/0001`, dapat dicetak/PDF.
- 07.6 Status tagihan dihitung dari pembayaran non-void (docs/02).
- 07.7 Void pembayaran oleh bendahara dengan alasan wajib; tagihan dihitung ulang; kuitansi tetap ada ditandai VOID.
- 07.8 Daftar tunggakan (filter kelas, periode, jenis) dengan total sisa.
- 07.9 Wali melihat tagihan, riwayat bayar, dan tunggakan anaknya; tagihan baru/pembayaran/jatuh tempo memicu notifikasi.

## Endpoint
`/api/v1/jenis-tagihan` (CRUD); `/api/v1/tagihan` (GET, POST, `POST /tagihan/massal`, PUT, `POST /tagihan/:id/batal`); `POST /api/v1/tagihan/:id/pembayaran`; `POST /api/v1/pembayaran/:id/void`; `GET /api/v1/pembayaran/:id/kuitansi`; `GET /api/v1/tunggakan`; wali: `/api/v1/wali/santri/:id/tagihan|pembayaran`.

## Acceptance Criteria
- AC-07.1 Tagihan massal untuk 200 santri selesai < 5 s; duplikat periodik dilewati dan dilaporkan.
- AC-07.2 Pembayaran > sisa tagihan → 422.
- AC-07.3 Dua cicilan sampai total = nominal → status `lunas`; sebelum itu `sebagian`.
- AC-07.4 Void pembayaran → status tagihan dihitung ulang (mis. `lunas → sebagian`); alasan wajib; tidak ada hard delete.
- AC-07.5 `Idempotency-Key` sama pada POST pembayaran tidak membuat pembayaran ganda.
- AC-07.6 Nomor kuitansi unik dan berurutan per bulan (transaksi + unique constraint + retry); tidak ada duplikat pada pembuatan beruntun.
- AC-07.7 Tunggakan = jatuh tempo lewat & status belum/sebagian; total sisa benar pada dataset uji.
- AC-07.8 Hanya bendahara yang dapat mencatat/void (role lain 403); wali santri lain → 404.
- AC-07.9 Pembayaran dan void tercatat di audit_log.
