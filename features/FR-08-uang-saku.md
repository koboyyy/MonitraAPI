# FR-08 — Uang Saku
Fase: API saja · Prioritas: Must · Iterasi 3 · Aktor: bendahara (CRU, void), admin/pimpinan (R), wali (R own) · Rujukan: docs/02 (uang_saku_transaksi)

## Requirements
- 08.1 Ledger per santri: transaksi `setor` (uang masuk dari wali) dan `tarik` (diambil santri), dengan tanggal, jumlah, keterangan.
- 08.2 `saldo_setelah` dihitung & disimpan atomik per transaksi; saldo tidak boleh negatif (tarik > saldo → ditolak).
- 08.3 Void transaksi dengan alasan; saldo transaksi berikutnya dihitung ulang konsisten.
- 08.4 Mutasi/riwayat per santri + filter periode; saldo terkini ditampilkan di profil.
- 08.5 Wali melihat saldo & mutasi anaknya; notifikasi saat ada transaksi.
- 08.6 Laporan mutasi uang saku harian/bulanan (masuk ke FR-11).

## Endpoint
`GET /api/v1/uang-saku?santri_id=`, `POST /api/v1/uang-saku`, `POST /api/v1/uang-saku/:id/void`; `GET /api/v1/wali/santri/:id/uang-saku`.

## Acceptance Criteria
- AC-08.1 Tarik melebihi saldo → 422, saldo tidak berubah.
- AC-08.2 Transaksi beruntun/bersamaan pada santri sama menghasilkan saldo benar (transaksi atomik; tidak mengandalkan `lockForUpdate` karena SQLite).
- AC-08.3 Void transaksi → saldo seluruh transaksi sesudahnya konsisten; void yang membuat saldo negatif → 409.
- AC-08.4 `Idempotency-Key` mencegah transaksi ganda.
- AC-08.5 Hanya bendahara yang dapat mencatat/void; wali hanya baca anaknya.
- AC-08.6 Semua mutasi tercatat di audit_log.
