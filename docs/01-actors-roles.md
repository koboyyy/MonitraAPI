# 01 — Aktor & Hak Akses

## Role (nilai enum `users.role`)
| Role | Klien kelak | Deskripsi |
|---|---|---|
| `admin` | Web (kelak) | Admin/Operator: kelola data induk & pengguna |
| `pimpinan` | Web (kelak) | Lihat semua dashboard/laporan, menyetujui |
| `kepala_pengasuhan` | Web (kelak) | Kelola disiplin: perizinan, pelanggaran, pembinaan |
| `bendahara` | Web (kelak) | Kelola keuangan |
| `ustadz` | Web (kelak) | Catat aktivitas & kehadiran, pelanggaran (musyrif) |
| `wali` | Mobile (kelak) | Pantau anak sendiri, kelola perizinan anak, terima notifikasi |

## Matriks hak akses
C=buat, R=lihat, U=ubah, D=hapus/void, A=setujui, `own`=hanya milik sendiri/anak sendiri, `—`=tanpa akses

| Sumber daya | admin | pimpinan | kepala_pengasuhan | bendahara | ustadz | wali |
|---|---|---|---|---|---|---|
| Pengguna | CRUD | R | — | — | — | — |
| Data induk (santri/wali/ustadz/kelas/asrama) | CRUD | R | R | R | R | — |
| Master kegiatan, jenis pelanggaran, jenis tagihan | CRUD | R | CRUD (pelanggaran) | CRUD (tagihan) | R | — |
| Aktivitas harian | R | R | R | — | CRU | R own |
| Kehadiran | R | R | CRU | — | CRU | R own |
| Perizinan | CRU (catat atas nama), berangkat/kembali, batalkan | R | CRU, A (setuju/tolak), berangkat/kembali, batalkan | — | R scoped, CRU atas nama, A, berangkat/kembali, batalkan | CRUD own (U/D hanya saat menunggu) |
| Pelanggaran & pembinaan | R | R | CRUD | — | CR | R own |
| Tagihan | R | R | — | CRU | — | R own |
| Pembayaran | R | R | — | C, D(void) | — | R own |
| Uang saku | R | R | — | CRU, D(void) | — | R own |
| Streak & lencana | R | R | R | — | R scoped | R own |
| Rapor mingguan | R, atur jadwal | — | — | — | R scoped, catatan, kirim | R own (terkirim) |
| Notifikasi | — | — | — | — | — | R own |
| Dashboard | R | R (semua) | R (disiplin) | R (keuangan) | R (kegiatan) | R own |
| Laporan | R | R | R (disiplin) | R (keuangan) | R (kegiatan) | R own (ringkasan) |
| Audit log | R | R | — | — | — | — |

Catatan: `ustadz` dibatasi pada santri dalam kelas/asrama binaannya (`ustadz_kelas` / `asrama.musyrif_id`).
Pada fase API, semua role memakai endpoint `/api/v1` yang sama dengan token Sanctum; pembatasan murni oleh role.
Perizinan: penyetuju = ustadz (binaan) & kepala_pengasuhan (D-27); admin/pimpinan tidak menyetujui. Rapor mingguan memuat skor privat: hanya admin, ustadz, wali.
Aturan: kombinasi yang tidak tertulis = **ditolak (403)**.
Pendaftaran mandiri akun wali (FR-16) hanya tersedia pada lingkungan lokal dan tidak memberi akses ke santri di luar profil wali yang ditautkan.
