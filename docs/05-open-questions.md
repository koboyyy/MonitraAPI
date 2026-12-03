# 05 — Open Questions & Keputusan Default

Agen memakai kolom **Default** sampai pertanyaan dijawab.

| ID | Pertanyaan | Default | Status |
|---|---|---|---|
| D-01 | Stack backend | Laravel + SQLite (sementara) | **Diputuskan** |
| D-15 | Teknologi frontend web & mobile? | `[DITUNDA]` — diputuskan di fase berikutnya | Ditunda |
| D-02 | `kepala_pengasuhan` role terpisah dari `admin`? | Ya, terpisah | Terbuka |
| D-03 | Kanal notifikasi selain push (WA/SMS)? | Hanya FCM push + in-app (tanpa integrasi eksternal) | Terbuka |
| D-04 | Satu akun wali untuk >1 anak? | Ya | Default |
| D-05 | Periode akumulasi poin? | Tahun ajaran berjalan (1 Jul–30 Jun; tahun ajaran N = 1 Jul N s/d 30 Jun N+1 lewat `config/pesantren.php`, tanpa reset terpisah) | Default diterapkan |
| D-06 | Nominal SPP seragam/per kelas? | `jenis_tagihan.nominal_default`, bisa di-override per tagihan | Default |
| D-07 | Pembayaran cicilan? | Diizinkan (status `sebagian`) | Default |
| D-08 | Siapa menyetujui perizinan? | `kepala_pengasuhan` atau `pimpinan`; durasi ≥ 3 hari wajib `pimpinan` untuk semua jenis perizinan | Default |
| D-09 | Field detail tahfidz dan batas jumlah ayat tiap surah? | surah (1–114), ayat_awal, ayat_akhir, nilai (0–100); ayat_awal minimal 1 dan tidak melebihi ayat_akhir. Batas ayat tiap surah tidak divalidasi sampai data surah tersedia. | Field diterapkan; validasi batas ayat ditunda |
| D-10 | Format kuitansi/laporan resmi? | Template generik + nama pondok dari pengaturan | Terbuka |
| D-11 | Impor data awal CSV/Excel? | Ya (Should, FR-02) | Default |
| D-12 | Hosting & domain? | VPS tunggal + web server + HTTPS (SQLite file harus di disk persisten dan di-backup) | Terbuka |
| D-13 | Ambang poin & tindak lanjut? | Dikonfigurasi admin; tanpa nilai bawaan di produksi (tanpa ambang terkonfigurasi tidak ada santri yang ditandai) | Default diterapkan |
| D-14 | Batas tarik uang saku? | Dicatat bendahara; tanpa batas | Terbuka |
| D-16 | Kapan & bagaimana pindah SQLite → MySQL? | Setelah fase API stabil / sebelum produksi multi-pengguna; migrasi portabel, jalankan test suite di MySQL, impor data via dump | Terbuka |
| D-17 | AC-01.5 meminta tes penolakan untuk semua role, termasuk `admin`, pada endpoint FR-01. Endpoint FR-01 mana yang harus menolak admin? | Admin diizinkan pada semua endpoint FR-01 yang menjadi haknya; tes penolakan dijalankan untuk role yang memang tidak berhak, sementara hak admin diuji sebagai allow. | Default diterapkan; perlu konfirmasi |
| D-18 | Cakupan logout Sanctum | Logout mencabut access token yang dipakai dan refresh token pasangannya; sesi/token pada perangkat lain tetap berlaku. | Default diterapkan |
| D-19 | Username dan kata sandi awal akun data induk | Wali memakai no_hp; jika bentrok saat impor, pakai NIS santri pada baris tersebut. POST wali manual yang bentrok tanpa NIS menghasilkan 409. Ustadz memakai no_hp dan bentrok menghasilkan 409. Kedua jenis akun diberi kata sandi acak, `must_change_password=true`, dan kata sandi awal ditampilkan sekali pada respons pembuatan. | Default diterapkan |
| D-20 | Pencocokan kelas/asrama dan format tanggal impor | Nama kelas dan asrama harus cocok persis dengan data induk yang sudah ada (tidak dibuat otomatis). Tanggal teks memakai `YYYY-MM-DD`; tanggal serial XLSX diterima. Baris pertama adalah header dan nomor baris laporan mengikuti nomor baris spreadsheet. | Default diterapkan |
| D-21 | Penghapusan kelas/asrama dengan relasi nonaktif | Penghapusan ditolak selama masih ada santri (termasuk lulus/keluar), binaan kelas, atau penugasan musyrif asrama; hapus relasi terlebih dahulu agar referensi historis tetap aman. | Default diterapkan |
| D-22 | Kredensial wali dari impor massal | Respons impor memuat kredensial awal satu kali hanya untuk wali baru yang berhasil dibuat; wali yang ditautkan tidak mengembalikan kredensial. Kredensial tidak disimpan plaintext maupun dicatat ke audit. | Default diterapkan |
| D-23 | Bentuk respons ringkasan santri sebelum fitur terkait | `profil` berisi resource santri; `ringkasan` berisi blok `kehadiran`, `pelanggaran`, `perizinan`, dan `keuangan`. Nilai agregat awal 0, persentase kehadiran null; FR terkait mengisi nilai tanpa mengubah bentuk kontrak. | Default diterapkan |
| D-24 | Apakah santri boleh tersimpan tanpa wali untuk kebutuhan notifikasi? | `santri.wali_id` wajib sesuai skema FR-02; pertahankan kewajiban ini. NotifyService tetap mencatat warning dan mengabaikan data bila relasi wali tidak dapat ditemukan. | Default diterapkan; bila aturan bisnis berubah, ubah FR-02 dan skemanya terlebih dahulu |
| D-25 | Transaksi uang saku untuk santri berstatus lulus/keluar | Tolak transaksi kecuali penarikan yang mengosongkan saldo saat ini; setelah saldo nol tidak ada transaksi lanjutan untuk santri nonaktif. | Default diterapkan |
| D-26 | `ref_id` notifikasi untuk pembatalan uang saku | Notifikasi pembatalan memakai ID baris `audit_log` mutasi void sebagai `ref_id` agar berbeda dari notifikasi setor/tarik untuk transaksi yang sama; judulnya `Pembatalan transaksi uang saku`. | Default diterapkan; perlu konfirmasi |
| D-27 | Konflik matriks hak akses aktivitas FR-03 | Matriks lama mencantumkan admin hanya `R`, sedangkan requirement 03.6/AC-03.5 memberi admin hak koreksi kapan saja; FR-03 juga mengizinkan admin sebagai operator. Ikuti FR-03: admin `CRUD`, pimpinan `R`, kepala_pengasuhan `RU` dalam 7 hari, ustadz `CRU` pada santri binaan dengan koreksi oleh pencatat dalam 7 hari, wali `R own`. | Default diterapkan; matriks `docs/01` dikoreksi |
| D-28 | Field apa yang dapat dikoreksi pada aktivitas? | Untuk mempertahankan identitas dan tanggal historis, hanya `ringkasan` dan `detail` yang dapat diubah; santri, jenis kegiatan, dan tanggal tidak dapat dipindah setelah dicatat. Detail non-tahfidz ditolak. | Default konservatif diterapkan |
| D-29 | Konflik matriks hak akses `ambang_poin` antara `docs/01` dan FR-06 (06.4) | Matriks `docs/01` sebelumnya belum mencantumkan baris `Ambang poin`. Ikuti FR-06: hanya `admin` yang menulis `ambang_poin`; `admin`, `pimpinan`, dan `kepala_pengasuhan` membaca; `bendahara`, `ustadz`, dan `wali` ditolak (403). | Default diterapkan; matriks `docs/01` dilengkapi |
| D-30 | Aturan `perlu_pembinaan` dan privasi pembinaan untuk wali | Default konservatif: `perluPembinaan` bernilai `true` jika ada ambang tercapai DAN tidak ada pembinaan (status apa pun) bertanggal `>=` tanggal pelanggaran terakhir pada tahun ajaran berjalan. Demi privasi konseling, respons pembinaan untuk wali tidak memuat `catatan` maupun data `petugas`, dan notifikasi `pembinaan_baru` tidak menyertakan `catatan`. | Default konservatif diterapkan |
| D-31 | Perubahan `jenis_pelanggaran_id` saat `PUT /pelanggaran/{id}` | Jika `jenis_pelanggaran_id` diganti (wajib ke jenis yang aktif), `poin` disalin ulang dari master jenis baru; jika tidak diganti, `poin` historis tetap dipertahankan. | Default diterapkan |
| D-32 | Konvensi angka hari (0–6) pada `jenis_kegiatan.hari` | Mengikuti `Carbon::dayOfWeek` (`0 = Minggu`, `1 = Senin`, ..., `6 = Sabtu`). | Default diterapkan |
| D-33 | Parameter konfigurasi dashboard dan rentang hari terakhir | Default di `config/pesantren.php`: `dashboard.jatuh_tempo_hari = 7`, `dashboard.alpa_berulang_min = 3`, `dashboard.alpa_berulang_hari = 14`, `dashboard.top_list = 5`. Rentang N hari terakhir (mis. 30 hari kehadiran atau 14 hari alpa berulang) dihitung inklusif dari `hari_ini - (N - 1)` s/d `hari_ini` pada zona waktu `Asia/Jakarta`. | Default diterapkan |
| D-34 | Nilai kosong pada `AC-10.6` dan penundaan cache dashboard | Bila belum ada data, hitungan/total bernilai `0`, daftar bernilai `[]`, dan persentase kehadiran bernilai `null` (konsisten dengan FR-04). Cache dashboard belum diterapkan pada tahap ini; bila beban meningkat dapat ditambahkan cache TTL pendek dengan kunci per role (+ per user untuk ustadz). | Default diterapkan; cache ditunda |

Catatan D-08/FR-05: durasi adalah selisih tanggal `tgl_rencana_kembali - tgl_mulai` tanpa menghitung hari inklusif; pencatatan berangkat boleh dilakukan kapan saja setelah izin disetujui.
