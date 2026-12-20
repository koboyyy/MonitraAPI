# FR-15 — Rapor Mingguan Otomatis
Fase: API saja (perluasan) · Prioritas: Must · Sumber: brief SantriLink (FT-28, W-U7, M-07, Bab 4)
Aktor: ustadz (scoped: catatan, siap, kirim), admin (baca, pengaturan), wali (rapor terkirim anak sendiri) · Rujukan: docs/02 (rapor_mingguan, pengaturan), FR-04/06/07/09/14, D-21..D-26
Prasyarat: FR-01..FR-12, FR-14.

## Aturan
- 15.1 Periode = 7 hari berakhir pada tanggal terbit (D-21). Default terbit Jumat 16:00 Asia/Jakarta; dapat diatur admin.
- 15.2 Status: `draf→siap_kirim→terkirim`. Draf dibuat otomatis untuk semua santri aktif `siapkan_jam_sebelum` jam (default 24) sebelum terbit. Draf & siap_kirim sama-sama dikirim otomatis pada jadwal. Saat terkirim isi DIBEKUKAN (snapshot JSON, `versi_skema=1`); rapor terkirim tidak dapat diubah.
- 15.3 Catatan ustadz ≤300 karakter, teks polos (tag dibuang), hanya sebelum terkirim; menyimpan catatan → `siap_kirim`.
- 15.4 Isi (satu struktur untuk pratinjau, wali, PDF): santri, periode, `pesan_pembuka`, `skor_karakter{tersedia,skor,kategori,perubahan_dari_minggu_lalu,pilar?}`. `pilar`, jika tersedia, berisi skor 0-100 untuk `ibadah_harian`, `kedisiplinan`, `tahfidz`, dan `kehadiran`. Bagian lain: `streak`, `kehadiran`, `disiplin{poin_minggu_ini,total_poin_tahun_ajaran,pelanggaran[],pembinaan_aktif}`, `tahfidz{jumlah_setoran,ringkasan[],rata_nilai}`, `tagihan{jumlah_belum_lunas,total_sisa,tunggakan,tagihan_terdekat,cicilan:null}`, `catatan_ustadz`, `saran_tindak_lanjut[1..3]`. Tanpa catatan pembinaan dan nama petugas.
- 15.5 Skor karakter & cicilan belum ada → `SkorKarakterProvider` (bawaan `NullSkorKarakterProvider` → `tersedia:false`), `cicilan:null` (D-23). Development seeder memberi skor contoh untuk empat pilar hanya pada rapor demo Wali Dev 1; ini bukan implementasi perhitungan skor produksi. `KategoriSkor::dari`: 85-100 Sangat Baik, 70-84 Baik, 55-69 Cukup, 0-54 Perlu Pendampingan.
- 15.6 `RaporBuilder` satu-satunya sumber isi; memanggil service sumber (rekap kehadiran, PoinService, aktivitas tahfidz, tagihan, StreakService), tanpa rumus baru.
- 15.7 `SaranGenerator` deterministik, berprioritas: alpa ≥1; persen hadir <80; poin >0; tagihan jatuh tempo ≤7 hari/tunggakan; streak putus; mendekati lencana (≤3 hari); setoran 0; tanpa pemicu → apresiasi. Nada lembut, tanpa kata menakutkan.
- 15.8 Kirim: transaksi per rapor → snapshot → `notify(RAPOR_MINGGUAN, ref rapor_mingguan)` afterCommit. Kirim ulang: hanya terkirim; tanpa rapor/notifikasi baru; reset `push_status` & dispatch ulang.
- 15.9 `rapor:proses` (tiap 15 menit, idempoten, withoutOverlapping): siapkan draf + kirim yang jatuh tempo; error satu rapor tak menghentikan yang lain; 1 audit ringkasan per proses. Penjadwal murni `RaporScheduler` dengan jendela catch-up 48 jam.
- 15.10 Pengaturan `rapor`: `hari` (1-7), `jam` (HH:MM), `pesan_pembuka` (≤200), `siapkan_jam_sebelum` (1-72); hanya admin; berlaku untuk jadwal berikutnya (D-24).
- 15.11 Privasi: pimpinan, kepala, bendahara 403 (D-22); wali hanya rapor terkirim anaknya; tanpa peringkat antar santri.
- 15.12 PDF dompdf 1 halaman A4, escape penuh, footer "Rahasia - untuk wali santri"; berbagi ke WhatsApp dilakukan klien dengan PDF (D-26).

## Data
`rapor_mingguan`: santri_id, periode_mulai, periode_selesai, dijadwalkan_pada, status, catatan_ustadz, catatan_oleh, data(json), versi_skema, dikirim_pada, dikirim_oleh, notifikasi_id; unik(santri_id, periode_selesai). `pengaturan`: kunci(unik), nilai(json), diubah_oleh. Config default `rapor.*` di `config/pesantren.php`. TipeNotifikasi `RAPOR_MINGGUAN`.

## Endpoint
- Pengurus (admin, ustadz scoped): `GET /rapor-mingguan?kelas_id&status&periode_selesai` (meta: jadwal_terbit, sisa_detik, jumlah per status), `GET /rapor-mingguan/{id}`, `PUT /rapor-mingguan/{id}/catatan`, `POST .../siap|kirim|kirim-ulang` (ustadz saja), `GET .../pdf`.
- Wali (anak sendiri; draf & anak lain 404): `GET /wali/santri/{id}/rapor` (+ `rapor_berikutnya{jadwal_terbit}`); each archive item includes top-level `id` (rapor ID) to use with `GET .../rapor/{raporId}` and `GET .../rapor/{raporId}/pdf`.
- Admin: `GET|PUT /pengaturan/rapor`. Dokumentasi `docs/api/FR-15.http`.

## Acceptance Criteria
- AC-15.1 siapkanDraf: 1 draf per santri aktif; idempoten.
- AC-15.2 RaporScheduler (tabel kasus): default Jumat 16:00; hari/jam diubah; periode 7 hari; catch-up <48 jam, >48 jam → pekan berikut.
- AC-15.3 Isi rapor identik dengan service sumber pada dataset tetap.
- AC-15.4 Skor `tersedia:false` (provider bawaan); dengan provider palsu skor, kategori, perubahan benar; cicilan null.
- AC-15.5 Catatan 300 ok, 301 → 422; tag dibuang; hanya ustadz binaan (admin 403); setelah terkirim 409.
- AC-15.6 Alur status; snapshot beku (ubah data sumber tak mengubah rapor terkirim); kirim biasa pada terkirim 409.
- AC-15.7 Kirim ulang tanpa rapor/notifikasi baru; push direset; ada audit.
- AC-15.8 1 notifikasi RAPOR_MINGGUAN per rapor ke wali yang tepat; gagal notify tak menggagalkan kirim.
- AC-15.9 Wali: hanya terkirim; anak lain 404; arsip terbaru dulu; `rapor_berikutnya` benar.
- AC-15.10 PDF %PDF, 1 halaman, tanpa catatan pembinaan/nama petugas. AC-15.11 Struktur pratinjau = tampilan wali = snapshot.
- AC-15.12 Pengaturan: admin saja, validasi, tak mengubah jadwal rapor yang sudah ada.
- AC-15.13 SaranGenerator tabel kasus; 1-3 saran; lolos pemeriksaan kata terlarang. AC-15.14 `sisa_detik` & `jadwal_terbit` benar.
- AC-15.15 Pimpinan/kepala/bendahara 403; tak ada peringkat. AC-15.16 `rapor:proses` idempoten, tahan error satu rapor, chunk, 1 audit ringkasan.
- AC-15.17 Matriks peran lengkap. Perf (manual, grup `perf`): kirim 1.000 rapor <120 dtk, catat hasil.

## Ditunda
Skor karakter (FT-23), cicilan termin (FT-26), peringatan dini (FT-25), pengaturan sistem selain rapor (FT-29), kirim massal per kelas, UI hitung mundur & tombol WhatsApp.
