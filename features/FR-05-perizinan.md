# FR-05 — Perizinan (Keluar / Pulang / Sakit)
Fase: API saja · Prioritas: Must · Iterasi 3 · Sumber: brief SantriLink (FT-13, FT-14, W-U5, M-08..M-10, Alur 3)
Aktor: wali (CRUD anak sendiri), ustadz (binaan) & kepala_pengasuhan (proses), admin/pimpinan (baca) · Rujukan: docs/01 (Perizinan), docs/02 (perizinan, kehadiran, jenis_kegiatan), D-27..D-34
Prasyarat: FR-01, FR-02, FR-03, FR-09 inti. Bila FR-05 versi lama sudah dibangun: kerjakan sebagai refaktor + migrasi data (lihat bagian terakhir).

## Aturan
- 05.1 Jenis: `keluar|pulang|sakit`. Waktu `mulai_pada`, `selesai_pada` (datetime, Asia/Jakarta). Alasan wajib (≤1000). Lampiran opsional (jpg/png/pdf ≤2 MB, 1 per pengajuan, disk privat, nama acak, unduh terotorisasi).
- 05.2 `status`: `menunggu|disetujui|ditolak|dibatalkan`. menunggu→disetujui|ditolak|dibatalkan; disetujui→dibatalkan (hanya pengurus, wajib `alasan_pembatalan`, hanya bila `realisasi=belum_berangkat`); ditolak & dibatalkan = akhir.
- 05.3 `realisasi` (hanya saat disetujui): `belum_berangkat→sedang_izin→kembali|terlambat_kembali`. Terlambat bila `kembali_aktual > selesai_pada + toleransi_menit` (default 0); `terlambat_menit` dihitung, tidak disimpan.
- 05.4 Wali: buat/lihat/ubah/hapus HANYA untuk anak sendiri; ubah & hapus hanya saat `menunggu` (selain itu 409 `IZIN_SUDAH_DIPROSES`). Hapus = soft delete → `dibatalkan` (`dibatalkan_oleh`=wali), hilang dari daftar/detail wali (404), tetap terlihat di tab Dibatalkan pengurus.
- 05.5 Pengurus (ustadz scoped, kepala, admin) boleh mencatat atas nama wali (`diajukan_oleh`=pengurus). Setuju/tolak: ustadz (santri binaan) & kepala_pengasuhan; admin/pimpinan tidak (403). Tolak wajib `catatan_keputusan`; setuju opsional. Pengajuan dibatalkan tak dapat diproses (409 `PENGAJUAN_DIBATALKAN`).
- 05.6 Batas: selesai ≥ mulai; durasi ≤90 hari; maks 5 `menunggu` per santri (422 `BATAS_PENGAJUAN`); mulai di masa lalu boleh (izin susulan). Tumpang tindih dengan izin `menunggu|disetujui` santri yang sama → 409; rentang berdampingan boleh.
- 05.7 Transisi memakai update bersyarat (`where status=asal`) dalam `DB::transaction`; affected rows 0 → 409. Jangan `lockForUpdate`.
- 05.8 Linimasa: Diajukan → Diproses (turunan, bukan status) → Disetujui|Ditolak|Dibatalkan + catatan.
- 05.9 Respons wali memuat `catatan_keputusan`, TANPA nama/akun pengurus (hanya peran).
- 05.10 Notifikasi ke wali (afterCommit, tak menggagalkan transaksi): disetujui, ditolak (isi tanpa catatan), berangkat, kembali, terlambat_kembali, dibatalkan oleh pengurus, diajukan hanya bila dicatat pengurus. Aksi wali sendiri tidak dinotifikasi. Tipe: PERIZINAN_DIAJUKAN/DISETUJUI/DITOLAK/BERANGKAT/KEMBALI/TERLAMBAT_KEMBALI/DIBATALKAN.
- 05.11 Semua transisi → `audit_log`.

## Integrasi kehadiran (terisi otomatis & terkunci)
- 05.12 `MaterialisasiKehadiranIzin`: untuk tiap tanggal (mulai..min(selesai, hari ini)) dan tiap kegiatan aktif terjadwal yang jendela waktunya beririsan dengan [mulai_pada, selesai_pada] (sesi.mulai < izin.selesai ∧ izin.mulai < sesi.selesai; tanggal ≥ tgl_masuk), buat baris `kehadiran` bila belum ada: status `sakit` (jenis sakit) atau `izin`; `perizinan_id` terisi (= terkunci); tanpa notifikasi. Baris manual yang sudah ada tak diubah (D-30). Dipanggil saat setuju dan oleh command `perizinan:terapkan-kehadiran` (harian 00:10, idempoten, chunk 200, `--tanggal=`).
- 05.13 Izin disetujui dibatalkan → hapus hanya baris dengan `perizinan_id` itu; kirim ulang event subuh (bila FR-14 ada); audit jumlah baris.
- 05.14 FR-04: `/kehadiran/form` menandai baris terkunci; ubah ke status berbeda → 409 `KEHADIRAN_TERKUNCI_IZIN`; status sama → diabaikan.
- 05.15 `izinDisetujuiPada(santriIds, tanggal)` menggantikan `izinAktifPadaTanggal`; perbarui semua pemanggil. Dampak hilir: FR-10 (ustadz: kartu `perizinan_menunggu`; `izin_aktif`=disetujui+sedang_izin; `izin_terlambat_kembali`=sedang_izin & sekarang>selesai_pada), FR-11 LP-03, ringkasan santri.

## Endpoint (`/api/v1`)
Pengurus (admin, pimpinan, kepala, ustadz scoped; bendahara & wali 403):
- `GET /perizinan?status&jenis&kelas_id&santri_id&dari&sampai` (meta.counts per status), `GET /perizinan/{id}`, `GET /perizinan/aktif?terlambat=`, `GET /perizinan/{id}/lampiran`
- `POST /perizinan` (idempotent), `PUT /perizinan/{id}` (hanya menunggu)
- `POST /perizinan/{id}/setujui|tolak` (ustadz scoped, kepala); `/berangkat|/kembali|/batalkan` (ustadz scoped, kepala, admin). `/batal` lama diganti `/batalkan`.
Wali (anak sendiri; lainnya 404): `GET|POST /wali/santri/{id}/perizinan` (POST idempotent, throttle 10/mnt), `GET|PUT|DELETE /wali/santri/{id}/perizinan/{izinId}` (DELETE → 204), `GET .../lampiran`. Field `ubah_hapus_diizinkan` pada daftar/detail.
Dokumentasi: `docs/api/FR-05.http` (error: IZIN_SUDAH_DIPROSES, PENGAJUAN_DIBATALKAN, BATAS_PENGAJUAN, KEHADIRAN_TERKUNCI_IZIN).

## Acceptance Criteria
- AC-05.1 Matriks transisi (data provider) sesuai 05.2; selain itu 409.
- AC-05.2 Validasi: selesai<mulai, >90 hari, alasan kosong, jenis tak dikenal, lampiran invalid → 422.
- AC-05.3 Tolak tanpa catatan 422; setuju tanpa catatan 200.
- AC-05.4 Realisasi: berangkat hanya dari belum_berangkat; kembali tepat batas → kembali, +1 menit → terlambat_kembali dengan `terlambat_menit`; toleransi dihormati.
- AC-05.5 Tumpang tindih 409; berdampingan boleh; ditolak/dibatalkan tak dihitung.
- AC-05.6 Tiap transisi: 1 audit + notifikasi sesuai 05.10 ke wali yang tepat; kegagalan notify tak menggagalkan.
- AC-05.7 Matriks peran semua endpoint × role: bendahara 403; pimpinan hanya GET; admin tak bisa setuju/tolak; ustadz di luar binaan 404/list kosong; kepala semua santri.
- AC-05.8 Wali buat untuk anak sendiri 201 (menunggu); anak wali lain 404; >5 menunggu 422; Idempotency-Key tak menggandakan.
- AC-05.9 Wali ubah/hapus saat menunggu berhasil; setelah diproses 409; DELETE → dibatalkan, hilang dari wali (404), terlihat pengurus.
- AC-05.10 Proses pada izin dibatalkan 409; balapan wali-hapus vs ustadz-setuju: satu menang, satunya 409.
- AC-05.11 Lampiran: tipe/ukuran, nama acak, disk privat; unduh wali pemilik/pengurus berhak; lainnya 403/404.
- AC-05.12 Linimasa benar untuk tiap status; respons wali tanpa nama pengurus.
- AC-05.13 Integrasi kehadiran: hanya sesi beririsan; baris manual (termasuk alpa) tak diubah; tanpa notifikasi; command idempoten & catch-up; terkunci (409/diabaikan); batal izin menghapus hanya baris turunan.
- AC-05.14 Migrasi data lama sesuai tabel konversi; reversibel.
- AC-05.15 Dashboard, LP-03, ringkasan konsisten dengan definisi baru; AC-10.2 versi laporan tetap lulus.
- AC-05.16 Daftar pengurus: counts benar, filter, jumlah query konstan (10 vs 100 izin).
- AC-05.17 Sapuan otomatis: rute tulis yang dapat dijangkau wali hanya perizinan anak, device-token, profil/kata sandi; lainnya 403.

## Konversi data lama (bila ada)
diajukan→menunggu; disetujui→disetujui+belum_berangkat; sedang_izin→disetujui+sedang_izin; kembali/terlambat_kembali→disetujui+realisasi sama; ditolak/dibatalkan tetap. `tgl_mulai`→`mulai_pada` 00:00:00; `tgl_rencana_kembali`→`selesai_pada` 23:59:59; `disetujui_oleh`→`diputuskan_oleh`; `diputuskan_pada`=updated_at.
Kolom baru: `diputuskan_pada`, `realisasi`, `lampiran_path`, `dibatalkan_oleh`, `dibatalkan_pada`, `alasan_pembatalan`; `kehadiran.perizinan_id`.
Konfigurasi: `perizinan.maks_hari=90`, `maks_menunggu_per_santri=5`, `toleransi_menit=0`.

## Ditunda
Notifikasi ke ustadz/kepala untuk pengajuan baru (D-34), batalkan izin disetujui oleh wali, kedaluwarsa otomatis, semua UI.
