# FR-02 — Data Induk (Santri, Wali, Ustadz, Kelas, Asrama)
Fase: API saja · Prioritas: Must (impor: Should) · Iterasi 1 · Aktor: admin (CRUD), lainnya R · Rujukan: docs/02

## Requirements
- 02.1 CRUD santri (NIS unik, kelas, asrama, wali, status aktif/lulus/keluar). Hapus = ubah status/arsip; tidak hard delete bila punya riwayat.
- 02.2 CRUD wali; saat wali dibuat otomatis buat akun `users` (username = no_hp atau NIS santri pertama; password acak ditampilkan sekali ke admin).
- 02.3 Satu wali dapat memiliki banyak santri; santri punya tepat satu wali.
- 02.4 CRUD ustadz/musyrif (+ akun role `ustadz`), penugasan binaan kelas (`ustadz_kelas`) dan musyrif asrama.
- 02.5 CRUD kelas & asrama.
- 02.6 Pencarian & filter santri (nama/NIS, kelas, asrama, status) dengan paginasi.
- 02.7 Impor santri+wali dari CSV/XLSX (template disediakan), validasi per baris, laporan baris gagal, mode pratinjau sebelum simpan. (Should)
- 02.8 Naik kelas massal (pindah kelas banyak santri sekaligus). (Could)

## Endpoint
`/api/v1/santri`, `/wali`, `/ustadz`, `/kelas`, `/asrama` (GET list/detail, POST, PUT, DELETE/arsip); `POST /api/v1/santri/import?preview=1`; `GET /api/v1/santri/import/template`.

## Aturan
NIS unik. Nomor HP format Indonesia (08… / +62…). Kelas/asrama tak dapat dihapus bila masih berisi santri aktif. `GET /api/v1/santri/:id/ringkasan` mengembalikan profil + ringkasan kehadiran, pelanggaran, perizinan, keuangan (agregat dari FR terkait).

## Acceptance Criteria
- AC-02.1 NIS duplikat → 422; wajib: nis, nama, kelas, wali.
- AC-02.2 Membuat wali baru membuat akun `wali` dengan `must_change_password=true`.
- AC-02.3 Dua santri dapat menunjuk wali yang sama; endpoint wali mengembalikan keduanya.
- AC-02.4 Hapus kelas/asrama berisi santri aktif → 409.
- AC-02.5 `ustadz` hanya melihat santri kelas/asrama binaannya pada list yang difilter role.
- AC-02.6 Impor 100 baris dengan 3 baris error → 97 tersimpan (setelah konfirmasi), 3 dilaporkan dengan nomor baris & alasan.
- AC-02.7 Semua create/update/arsip tercatat di audit_log.
