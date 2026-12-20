# 05 — Open Questions & Keputusan Default

Agen memakai kolom **Default** sampai pertanyaan dijawab.

| ID | Pertanyaan | Default | Status |
|---|---|---|---|
| D-01 | Stack backend | Laravel + SQLite (sementara) | **Diputuskan** |
| D-15 | Teknologi frontend web & mobile? | `[DITUNDA]` — diputuskan di fase berikutnya | Ditunda |
| D-02 | `kepala_pengasuhan` role terpisah dari `admin`? | Ya, terpisah | Terbuka |
| D-03 | Kanal notifikasi selain push (WA/SMS)? | Hanya FCM push + in-app (tanpa integrasi eksternal) | Terbuka |
| D-04 | Satu akun wali untuk >1 anak? | Ya | Default |
| D-05 | Periode akumulasi poin? | Tahun ajaran berjalan (1 Jul–30 Jun) | Terbuka |
| D-06 | Nominal SPP seragam/per kelas? | `jenis_tagihan.nominal_default`, bisa di-override per tagihan | Default |
| D-07 | Pembayaran cicilan? | Diizinkan (status `sebagian`) | Default |
| D-08 | (Diganti D-27) Siapa menyetujui perizinan? | — | Diganti |
| D-09 | Field detail tahfidz? | surah, ayat_awal, ayat_akhir, nilai (0–100) | Terbuka |
| D-10 | Format kuitansi/laporan resmi? | Template generik + nama pondok dari pengaturan | Terbuka |
| D-11 | Impor data awal CSV/Excel? | Ya (Should, FR-02) | Default |
| D-12 | Hosting & domain? | VPS tunggal + web server + HTTPS (SQLite file harus di disk persisten dan di-backup) | Terbuka |
| D-13 | Ambang poin & tindak lanjut? | Dikonfigurasi admin; tanpa nilai bawaan | Terbuka |
| D-14 | Batas tarik uang saku? | Dicatat bendahara; tanpa batas | Terbuka |
| D-16 | Kapan & bagaimana pindah SQLite → MySQL? | Setelah fase API stabil / sebelum produksi multi-pengguna; migrasi portabel, jalankan test suite di MySQL, impor data via dump | Terbuka |
| D-17 | Status terlambat dihitung memenuhi streak? | Ya (ubah di satu fungsi klasifikasi) | Default |
| D-18 | Hari lampau tanpa catatan kehadiran subuh? | Netral (tidak memutus streak) | Default |
| D-19 | Koreksi mundur pada streak/lencana? | Hitung ulang streak; lencana yang sudah diraih tidak dicabut | Default |
| D-20 | Notifikasi saat lencana baru? | Tidak ada (tidak di brief) | Default |
| D-21 | Periode rapor mingguan? | 7 hari berakhir pada tanggal terbit | Default |
| D-22 | Siapa membaca rapor di sisi pengurus? | Hanya admin & ustadz (memuat skor privat) | Default |
| D-23 | Skor karakter & cicilan di rapor? | Provider kosong/`null` sampai fitur dibangun | Default |
| D-24 | Perubahan pengaturan rapor? | Berlaku untuk jadwal berikutnya | Default |
| D-25 | Wali dengan banyak anak? | Satu notifikasi per rapor anak | Default |
| D-26 | Berbagi rapor ke WhatsApp? | Klien membagikan berkas PDF (tanpa tautan publik) | Default |
| D-27 | Penyetuju perizinan? | Ustadz (binaan) & kepala_pengasuhan; tanpa ambang durasi; admin/pimpinan hanya baca | Diputuskan (brief) |
| D-28 | Status perizinan? | menunggu/disetujui/ditolak/dibatalkan; berangkat/kembali di kolom `realisasi` | Diputuskan (brief) |
| D-29 | Status kehadiran dari izin? | `sakit` untuk jenis sakit; `izin` untuk keluar/pulang | Default |
| D-30 | Baris kehadiran manual saat izin disetujui susulan? | Tidak diubah; pengurus koreksi manual | Default |
| D-31 | Hapus oleh wali? | Soft delete → `dibatalkan` | Default |
| D-32 | Batas perizinan? | ≤90 hari; ≤5 menunggu per santri; mulai di masa lalu boleh | Default |
| D-33 | Tahap "Diproses" di linimasa? | Turunan, bukan status; konfirmasi ke tim desain | Terbuka |
| D-34 | Notifikasi ke ustadz/kepala untuk pengajuan baru? | Belum (butuh Pusat Notifikasi web) | Ditunda |
| D-35 | Payment gateway untuk SPP/donasi (brief) vs manual (SRS)? | Tetap manual sampai diputuskan; FR-13 belum ditulis | Terbuka |
| D-36 | Verifikasi pendaftaran mandiri wali? | Tanpa verifikasi hanya pada `local`; sebelum lingkungan lain dibuka perlu persetujuan pengurus | Default FR-16 |
| D-37 | Cakupan penutupan status peringatan? | Disimpan per santri/tahun ajaran dan snapshot total poin + ambang; tetap ditutup selama keduanya sama, aktif kembali jika berubah. Tidak mengubah data poin. | Default FR-06 |
