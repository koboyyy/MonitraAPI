# 01 — Aktor & Hak Akses

## Role (nilai enum `users.role`)
| Role | Klien kelak | Deskripsi |
|---|---|---|
| `admin` | Web (kelak) | Admin/Operator: kelola data induk & pengguna |
| `pimpinan` | Web (kelak) | Lihat semua dashboard/laporan, menyetujui |
| `kepala_pengasuhan` | Web (kelak) | Kelola disiplin: perizinan, pelanggaran, pembinaan |
| `bendahara` | Web (kelak) | Kelola keuangan |
| `ustadz` | Web (kelak) | Catat aktivitas & kehadiran, pelanggaran (musyrif) |
| `wali` | Mobile (kelak) | Read-only data anak sendiri + notifikasi |

## Matriks hak akses
C=buat, R=lihat, U=ubah, D=hapus/void, A=setujui, `own`=hanya milik sendiri/anak sendiri, `—`=tanpa akses

| Sumber daya | admin | pimpinan | kepala_pengasuhan | bendahara | ustadz | wali |
|---|---|---|---|---|---|---|
| Pengguna | CRUD | R | — | — | — | — |
| Data induk (santri/wali/ustadz/kelas/asrama) | CRUD | R | R | R | R | — |
| Master kegiatan, jenis pelanggaran, jenis tagihan | CRUD | R | CRUD (pelanggaran) | CRUD (tagihan) | R | — |
| Aktivitas harian | CRUD | R | RU* | — | CRU* | R own |
| Kehadiran | R | R | CRU | — | CRU | R own |
| Perizinan | CRU | R, A | CRU, A | — | R | R own |
| Pelanggaran & pembinaan | R | R | CRUD | — | CR | R own |
| Ambang poin | CRUD | R | R | — | — | — |
| Tagihan | R | R | — | CRU | — | R own |
| Pembayaran | R | R | — | C, D(void) | — | R own |
| Uang saku | R | R | — | CRU, D(void) | — | R own |
| Notifikasi | — | — | — | — | — | R own |
| Dashboard | R | R (semua) | R (disiplin) | R (keuangan) | R (kegiatan) | R own |
| Laporan | R | R | R (kehadiran, disiplin, ringkasan) | R (keuangan) | R (kehadiran & aktivitas binaan) | R own (ringkasan) |
| Audit log | R | R | — | — | — | — |

Catatan: `ustadz` dibatasi pada santri dalam kelas/asrama binaannya (`ustadz_kelas` / `asrama.musyrif_id`).
Pada fase API, semua role memakai endpoint `/api/v1` yang sama dengan token Sanctum; pembatasan murni oleh role.
Aturan: kombinasi yang tidak tertulis = **ditolak (403)**.

`*` Pada aktivitas harian, ustadz hanya mencatat untuk santri dalam cakupannya dan mengoreksi aktivitas yang
dicatatnya sampai 7 hari setelah tanggal kegiatan. `kepala_pengasuhan` dapat mengoreksi dalam batas 7 hari;
admin dapat membuat, mengoreksi kapan saja, dan menghapus. Pimpinan hanya membaca.
