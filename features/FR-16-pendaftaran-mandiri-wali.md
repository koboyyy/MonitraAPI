# FR-16 — Pendaftaran mandiri oleh wali

## Status
Pengembangan lokal. Pendaftaran tanpa verifikasi pengurus hanya tersedia di lingkungan `local`; harus ditinjau sebelum diaktifkan di lingkungan lain.

## Tujuan
Memungkinkan wali membuat akun dari formulir pendaftaran dan menghubungkan akun itu ke profil wali yang sudah terasosiasi dengan santri berdasarkan NIS.

## Batasan
- Hanya API; tidak membuat atau mengubah frontend maupun aplikasi mobile.
- Form mengirim nama wali, NIS santri, nomor WhatsApp, email, kata sandi, dan konfirmasi kata sandi.
- `POST /api/v1/auth/register/wali` mengembalikan akun baru dengan status `201`; wali masuk melalui endpoint login yang sudah ada.
- Akun baru menjadi akun tambahan pada profil wali yang sama. Relasi santri dan akun wali lama tidak dipindahkan atau dicabut.
- Pendaftaran tanpa verifikasi hanya boleh berhasil di lingkungan `local`.
- Akun baru ber-role `wali`.
- Pendaftaran NIS yang tidak ditemukan mengembalikan pesan generik tanpa informasi data santri.

## Kriteria penerimaan
- **AC-16.1** Pendaftar dapat membuat akun wali dengan data formulir yang valid dan NIS santri yang terdaftar.
- **AC-16.2** Akun baru terhubung ke profil wali dari santri tersebut tanpa mengubah profil wali atau menghapus akses akun lama.
- **AC-16.3** Pendaftar dapat masuk menggunakan email dan kata sandi baru; akun memiliki role wali.
- **AC-16.4** Pendaftaran ditolak untuk email duplikat, NIS yang tidak ditemukan, atau input yang tidak valid, tanpa membocorkan data santri.
- **AC-16.5** Endpoint pendaftaran ditolak di lingkungan selain `local` tanpa membuat perubahan.
- **AC-16.6** Akun tambahan hanya dapat membaca santri yang terhubung dengan profil wali tersebut; mutasi tetap mengikuti hak akses wali yang berlaku.
- **AC-16.7** Pembuatan akun dan pengaitan profil wali atomik serta tercatat di audit log tanpa kata sandi.
- **AC-16.8** Notifikasi untuk santri diterima oleh akun wali utama dan akun tambahan yang terhubung.

## Rujukan
- `docs/01-actors-roles.md` — hak akses wali.
- `docs/02-data-model.md` — relasi pengguna, wali, dan santri.
- `docs/03-api-conventions.md` — autentikasi dan format respons API.
- `docs/05-open-questions.md` — verifikasi pengaitan wali dan santri sebelum fitur dibuka di lingkungan selain lokal.
