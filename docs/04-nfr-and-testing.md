# 04 — NFR & Pengujian

## Non-functional requirements
| ID | Kategori | Persyaratan |
|---|---|---|
| NFR-01 | Performa | p95 < 500 ms list/detail pada ≥ 1.000 santri & 500.000 baris kehadiran (SQLite mode WAL + indeks sesuai docs/02; ukur ulang saat pindah MySQL) |
| NFR-02 | Keamanan | bcrypt cost ≥ 12 (`BCRYPT_ROUNDS=12`); HTTPS; security headers (middleware); CORS terbatas; rate limit; query terparameter; output di-escape; cegah IDOR; OWASP Top 10 |
| NFR-03 | Privasi | Data hanya untuk role berhak; wali hanya data anaknya; log tanpa password/token |
| NFR-04 | Ketersediaan | 99% jam operasional (06.00–22.00 WIB) |
| NFR-05 | Backup | DB otomatis harian (salin konsisten file SQLite via `VACUUM INTO`/`.backup`), retensi 14 hari, uji restore sebelum UAT |
| NFR-06 | Kegunaan | Pesan error/validasi API Bahasa Indonesia; payload ringkas untuk jaringan lambat (paginasi wajib). `[DITUNDA]`: kriteria UI web/mobile |
| NFR-07 | Keandalan | Transaksi DB atomik untuk pembayaran & uang saku; saldo tak negatif; tidak mengandalkan row lock (SQLite) |
| NFR-08 | Pemeliharaan | Laravel Pint (gaya kode); cakupan test Service ≥ 70% |
| NFR-09 | Auditabilitas | Mutasi + login + ekspor tercatat di `audit_log`, tak dapat diubah dari UI |
| NFR-10 | Kompatibilitas | API dapat dikonsumsi klien web & Android tanpa perubahan kontrak |

## Strategi uji
Database test = SQLite (in-memory/file terpisah). Sebelum migrasi ke MySQL: jalankan seluruh suite pada MySQL (D-16).
| Level | Alat | Cakupan |
|---|---|---|
| Unit | Pest | aturan bisnis (status tagihan, saldo, poin) |
| Integrasi API | Pest Feature test + SQLite test (`RefreshDatabase`) | tiap endpoint: sukses, validasi, role deny, IDOR wali |
| Keamanan | checklist OWASP | auth, akses, injeksi, upload |
| End-to-end API | `.http`/Postman/Pest | skenario di bawah, dijalankan berurutan lewat API |
| UAT di pondok | `[DITUNDA]` | menunggu frontend |

Setiap `AC-xx.n` = minimal satu test otomatis yang nama test-nya memuat ID tersebut.

## Checklist kualitas (Project Charter) → FR
- [ ] Data santri, wali, pengguna → FR-01, FR-02
- [ ] Aktivitas harian → FR-03
- [ ] Kehadiran & kedisiplinan → FR-04
- [ ] Perizinan → FR-05
- [ ] Pelanggaran, poin, pembinaan → FR-06
- [ ] Tagihan & pembayaran → FR-07
- [ ] Uang saku & laporan keuangan → FR-08, FR-11
- [ ] Notifikasi wali → FR-09
- [ ] Dashboard (endpoint data) → FR-10
- [ ] Laporan (export/print) → FR-11
- [ ] Access control per peran → FR-01 + `01-actors-roles.md`
- [ ] Keamanan, privasi, log aktivitas → FR-12 + NFR-02/03/09
- [ ] Streak subuh & lencana → FR-14 (brief SantriLink)
- [ ] Rapor mingguan otomatis → FR-15 (brief SantriLink)

## Skenario end-to-end API (pengganti UAT sementara)
1. Admin input/impor santri + wali → akun wali terbentuk → wali login via API.
2. Ustadz catat kehadiran subuh → wali terima notifikasi alpa.
3. Kepala pengasuhan catat perizinan pulang → pimpinan setujui → wali melihat status.
4. Ustadz catat pelanggaran → poin bertambah → pembinaan dibuat.
5. Bendahara buat tagihan SPP massal → catat pembayaran → kuitansi → wali lihat lunas.
6. Bendahara setor/tarik uang saku → saldo benar → void koreksi.
7. Pimpinan lihat dashboard & ekspor laporan PDF/XLSX.
8. Wali A mengakses santri wali B → ditolak.
