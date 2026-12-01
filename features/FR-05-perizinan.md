# FR-05 — Perizinan Keluar/Pulang
Fase: API saja · Prioritas: Must · Iterasi 2 · Aktor: kepala_pengasuhan/admin (CRU), pimpinan (R,A), ustadz (R), wali (R own) · Rujukan: docs/02 (perizinan)

## Requirements
- 05.1 Pengurus mencatat pengajuan izin atas permintaan wali/santri: jenis (keluar|pulang), alasan, tgl_mulai, tgl_rencana_kembali.
- 05.2 Alur status: `diajukan → disetujui | ditolak`; `disetujui → sedang_izin → kembali | terlambat_kembali`; `diajukan|disetujui → dibatalkan`.
- 05.3 Persetujuan oleh kepala_pengasuhan atau pimpinan (aturan ≥ 3 hari: pimpinan; D-08). Menyetujui/menolak mewajibkan catatan keputusan saat menolak.
- 05.4 Pencatatan kepergian (`sedang_izin`) dan kepulangan aktual (`kembali`); bila `tgl_kembali_aktual > tgl_rencana_kembali` status `terlambat_kembali`.
- 05.5 Daftar izin aktif & santri belum kembali melewati batas (pekerjaan harian pengurus).
- 05.6 Endpoint wali: daftar & status izin anaknya; tiap perubahan status memicu notifikasi (FR-09).

## Endpoint
`GET/POST /api/v1/perizinan`, `PUT /perizinan/:id`, `POST /perizinan/:id/setujui|tolak|berangkat|kembali|batal`; `GET /api/v1/wali/santri/:id/perizinan`.

## Acceptance Criteria
- AC-05.1 Transisi status di luar alur (mis. `ditolak → kembali`) → 409.
- AC-05.2 `tgl_rencana_kembali` < `tgl_mulai` → 422.
- AC-05.3 Menolak tanpa catatan → 422.
- AC-05.4 Pengembalian setelah batas → status `terlambat_kembali` dan menghitung selisih hari.
- AC-05.5 Santri tidak boleh memiliki dua izin tumpang tindih berstatus aktif → 409.
- AC-05.6 Setiap transisi membuat notifikasi ke wali + audit_log.
- AC-05.7 Ustadz tidak dapat menyetujui (403); kepala_pengasuhan tidak dapat menyetujui izin ≥ 3 hari (403) bila D-08 aktif.
