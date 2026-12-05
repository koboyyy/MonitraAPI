# FR-14 — Streak Subuh Berjamaah & Lencana
Fase: API saja (perluasan) · Prioritas: Must · Sumber: brief SantriLink (FT-24, M-05, Bab 4)
Aktor: wali (anak sendiri), ustadz (scoped), admin/pimpinan/kepala (baca); bendahara tanpa akses · Rujukan: docs/02 (jenis_kegiatan, kehadiran, streak_santri, lencana_santri), FR-03, FR-04, FR-10, D-17..D-20
Prasyarat: FR-01..FR-04, FR-10.

## Aturan
- 14.1 Streak = hari terjadwal berturut-turut santri memenuhi kegiatan `jenis_kegiatan.kode_sistem='subuh_berjamaah'` (kolom baru, unik; hanya admin yang mengisi lewat PUT /jenis-kegiatan).
- 14.2 Klasifikasi hari (hari sesuai `jenis_kegiatan.hari`, ≥ `tgl_masuk`; hari lain dilewati): hadir|terlambat → terpenuhi (+1) (D-17); izin|sakit → beku (tak putus, tak bertambah); alpa → putus (streak 0); tanpa catatan & tanggal < hari ini → beku netral (D-18); tanpa catatan & hari ini → belum tercatat (netral).
- 14.3 `streak_terpanjang` tidak pernah turun. Lencana pada 7/14/30/60/100 hari: sekali per ambang, pada tanggal ambang tercapai, tak pernah dicabut walau data dikoreksi (D-19). Nama lencana di config (`streak.lencana`).
- 14.4 Status: `belum_dikonfigurasi` (tak ada kegiatan berkode), `belum_mulai`, `aktif`, `beku`, `putus`. Tanpa kegiatan berkode → 200, bukan error.
- 14.5 Tanpa peringkat/perbandingan antar santri di endpoint, urutan, atau agregat mana pun.
- 14.6 Pesan di `lang/id/streak.php`: memotivasi, tanpa kata buruk/gagal/malas/hukuman/menyesal; pesan putus berisi ajakan memulai lagi.
- 14.7 Pembaruan: event `KehadiranSubuhDiubah` dari KehadiranService (afterCommit) HANYA untuk kegiatan berkode → job `HitungUlangStreak` (queue, unik per santri). Command `streak:hitung-ulang` (00:30, idempoten, chunk 200). Koreksi mundur menghitung ulang dari data.
- 14.8 `StreakCalculator::hitung` fungsi murni (tanpa DB/waktu sistem). Satu fungsi klasifikasi dipakai `hitungUlang` dan `kalender`.
- 14.9 Blok `streak` ditambahkan ke ringkasan santri (FR-10). Tidak ada notifikasi lencana (D-20).

## Data
`jenis_kegiatan.kode_sistem` (nullable, unik). `streak_santri`: santri_id (unik), streak_sekarang, streak_terpanjang, tanggal_mulai_streak, terakhir_terpenuhi, status, dihitung_sampai. `lencana_santri`: santri_id, ambang, diraih_pada, unik(santri_id, ambang). Config: `streak.lookback_hari=800`.

## Endpoint
- `GET /wali/santri/{id}/streak?bulan=YYYY-MM` (wali; anak lain 404)
- `GET /santri/{id}/streak?bulan=` (admin, pimpinan, kepala, ustadz scoped; bendahara 403)
Respons: `streak_sekarang, streak_terpanjang, status, tanggal_mulai_streak, keterangan, pesan, kalender{bulan,hari[{tanggal,status,keterangan}]}, lencana[{ambang,nama,terbuka,diraih_pada,syarat}], lencana_berikutnya{ambang,sisa_hari}`. Dokumentasi `docs/api/FR-14.http`.

## Acceptance Criteria
- AC-14.1 3 hari hadir berturut → 3 (calculator murni, tabel kasus). AC-14.2 terlambat terpenuhi.
- AC-14.3 Izin/sakit membekukan (5 hadir, 2 izin, 1 hadir → 6). AC-14.4 Alpa memutus; terpanjang tetap.
- AC-14.5 Hari tak terjadwal & sebelum tgl_masuk dilewati. AC-14.6 Hari lampau tanpa catatan netral; hari ini tak memutus/menambah.
- AC-14.7 Lencana sekali per ambang (unik), tak dicabut. AC-14.8 Terpanjang tak turun saat koreksi.
- AC-14.9 Simpan kehadiran subuh memperbarui streak; kegiatan lain tak men-dispatch job.
- AC-14.10 Koreksi mundur konsisten dengan hitung dari nol.
- AC-14.11 Akses: wali anak sendiri 200, anak lain 404, ustadz di luar binaan 404, bendahara 403; tak ada rute peringkat.
- AC-14.12 Semua pesan lolos pemeriksaan kata terlarang. AC-14.13 Command idempoten; query konstan 10 vs 100 santri.
- AC-14.14 Kalender bulanan konsisten dengan hitungUlang. AC-14.15 Tanpa kegiatan berkode → `belum_dikonfigurasi`; `kode_sistem` hanya admin & unik (duplikat 422).
- Ringkasan santri memuat blok streak konsisten dengan endpoint streak.

## Ditunda
Microfeedback web, notifikasi lencana, pengaturan ambang lencana lewat admin.
