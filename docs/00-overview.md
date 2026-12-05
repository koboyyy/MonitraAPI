# 00 — Overview

## Tujuan
Membangun sistem (fase 1: REST API; klien web pengurus dan mobile wali menyusul) agar pengurus dapat mencatat/mengelola data aktivitas, kedisiplinan, dan keuangan santri, dan wali dapat memantau anaknya secara online, cepat, transparan.

## Masalah yang diselesaikan
Pencatatan manual (rekap lambat, rawan hilang/salah), data disiplin tersebar, keuangan di buku kas/kuitansi, informasi ke wali terlambat, pelaporan terbatas jam & lokasi, tanpa backup.

## Fase pengembangan
Fase 1 (dokumen ini): **REST API saja** — seluruh logika bisnis, basis data, keamanan, notifikasi, laporan/ekspor. Fase berikutnya: frontend web pengurus dan aplikasi mobile wali yang mengonsumsi API ini. Item berlabel `[DITUNDA]` menunggu fase tersebut.

## Pengguna
Pimpinan Pesantren, Kepala Pengasuhan, Bendahara, Ustadz/Musyrif, Admin/Operator, Wali Santri. Detail: `01-actors-roles.md`.

## Cakupan (In scope)
Data induk · aktivitas harian · kehadiran/keterlambatan · perizinan keluar/pulang · pelanggaran/poin/pembinaan · tagihan/pembayaran/tunggakan · uang saku · notifikasi · dashboard · laporan (ekspor/cetak) · RBAC · audit log.

## Di luar cakupan (Out of scope)
Sistem akademik penuh (nilai/rapor mapel), kepegawaian, payment gateway/bank/sistem pemerintah, mode offline, multi-pesantren (hanya satu pondok mitra).

## Batasan (Constraints)
- Wali hanya mengakses data anaknya; satu-satunya yang boleh ditulis wali: perizinan anaknya, token perangkat, profil sendiri. Input lain hanya oleh pengurus (klien web kelak).
- Butuh koneksi internet untuk sinkronisasi.
- Pembayaran dicatat manual oleh bendahara.
- Implementasi pada satu pondok mitra.

## Asumsi
Pengguna punya kemampuan dasar smartphone/komputer; pondok punya internet stabil + perangkat; pengurus konsisten input data; data awal (santri, wali, tata tertib, jenis kegiatan, tagihan) siap didigitalisasi; kebutuhan stabil pasca implementasi; hosting tersedia.

## Glosarium
| Istilah | Arti |
|---|---|
| Santri | Siswa pondok |
| Wali | Orang tua/wali santri; dapat memiliki >1 santri |
| Musyrif | Pembina asrama |
| Halaqah/Tahfidz | Kelompok setoran hafalan Al-Qur'an |
| SPP | Iuran rutin bulanan |
| Tunggakan | Tagihan jatuh tempo yang belum lunas |
| Poin pelanggaran | Bobot pelanggaran, akumulatif |
| Pembinaan | Tindak lanjut atas pelanggaran |
| Void | Pembatalan transaksi keuangan dengan alasan (bukan hapus) |

## Kriteria keberhasilan
Komitmen pimpinan/pengurus, SDM siap, kerja sama semua pihak termasuk wali. Terukur: seluruh AC lulus, UAT disetujui pimpinan pesantren.

## Risiko utama → mitigasi
| Risiko | Level | Mitigasi |
|---|---|---|
| Kesiapan pengguna kurang | Hi | Pelatihan, sosialisasi, panduan |
| Infrastruktur pondok terbatas | Hi | Evaluasi jaringan/perangkat |
| Bug API | Med | Uji menyeluruh + UAT |
