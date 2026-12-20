<?php

namespace Database\Seeders;

use App\Enums\JenisKelamin;
use App\Enums\JenisPembinaan;
use App\Enums\KategoriKegiatan;
use App\Enums\KategoriPelanggaran;
use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPembinaan;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\TipeUangSaku;
use App\Models\Aktivitas;
use App\Models\AmbangPoin;
use App\Models\Asrama;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use RuntimeException;

class DevelopmentDataSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.admin.password');

        if (! is_string($password) || $password === '') {
            if (app()->environment('testing')) {
                $password = 'SeedTest!2026';
            } else {
                throw new RuntimeException('Atur ADMIN_PASSWORD sebelum menjalankan seeder pengembangan.');
            }
        }

        foreach ([
            ['name' => 'Administrator Dev', 'username' => 'dev-admin', 'role' => Role::Admin],
            [
                'name' => 'Ahmad Fauzi',
                'username' => 'ahmad-fauzi',
                'legacy_username' => 'dev-pimpinan',
                'role' => Role::Pimpinan,
            ],
            ['name' => 'Kepala Pengasuhan Dev', 'username' => 'dev-kepala-pengasuhan', 'role' => Role::KepalaPengasuhan],
            [
                'name' => 'Siti Aminah',
                'username' => 'siti-aminah',
                'legacy_username' => 'dev-bendahara',
                'role' => Role::Bendahara,
            ],
        ] as $account) {
            $this->seedUser(
                [$account['username'], $account['legacy_username'] ?? $account['username']],
                [
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'password' => $password,
                    'role' => $account['role'],
                    'is_active' => true,
                    'must_change_password' => false,
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ],
            );
        }

        foreach ([
            ['nama' => 'SPP', 'nominal_default' => 150000, 'periodik' => true],
            ['nama' => 'Daftar Ulang', 'nominal_default' => 500000, 'periodik' => false],
            ['nama' => 'Seragam', 'nominal_default' => 250000, 'periodik' => false],
        ] as $jenisTagihan) {
            JenisTagihan::query()->firstOrCreate(
                ['nama' => $jenisTagihan['nama']],
                [
                    'nominal_default' => $jenisTagihan['nominal_default'],
                    'periodik' => $jenisTagihan['periodik'],
                    'is_active' => true,
                ],
            );
        }

        $kelas = [
            Kelas::query()->firstOrCreate(['nama' => 'Kelas 1'], ['tingkat' => '1']),
            Kelas::query()->firstOrCreate(['nama' => 'Kelas 2'], ['tingkat' => '2']),
        ];
        $ustadzs = [];

        foreach ([
            [
                'name' => 'Muhammad Rizki',
                'username' => 'muhammad-rizki',
                'phone' => '081200000001',
            ],
            [
                'name' => 'Abdul Rahman',
                'username' => 'abdul-rahman',
                'phone' => '081200000002',
            ],
            [
                'name' => 'Ahmad Fauzan',
                'username' => 'ahmad-fauzan',
                'phone' => '081200000003',
            ],
        ] as $account) {
            $user = $this->seedUser(
                [$account['username'], $account['phone']],
                [
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'phone' => $account['phone'],
                    'password' => $password,
                    'role' => Role::Ustadz,
                    'is_active' => true,
                    'must_change_password' => false,
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ],
            );
            $ustadzs[] = Ustadz::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['nama' => $account['name'], 'no_hp' => $account['phone'], 'jabatan' => 'Musyrif'],
            );
        }

        $asramas = [
            Asrama::query()->firstOrCreate(
                ['nama' => 'Asrama A'],
                ['kapasitas' => 30, 'musyrif_id' => $ustadzs[0]->id],
            ),
            Asrama::query()->firstOrCreate(
                ['nama' => 'Asrama B'],
                ['kapasitas' => 20, 'musyrif_id' => $ustadzs[1]->id],
            ),
        ];
        $ustadzs[0]->kelas()->syncWithoutDetaching([$kelas[0]->id]);
        $ustadzs[1]->kelas()->syncWithoutDetaching([$kelas[1]->id]);
        $ustadzs[2]->kelas()->syncWithoutDetaching([$kelas[0]->id, $kelas[1]->id]);

        $walis = [];

        foreach ([
            ['name' => 'Budi Santoso', 'username' => 'budi-santoso', 'phone' => '081300000001'],
            ['name' => 'Siti Rahmawati', 'username' => 'siti-rahmawati', 'phone' => '081300000002'],
            ['name' => 'Andi Pratama', 'username' => 'andi-pratama', 'phone' => '081300000003'],
            ['name' => 'Dewi Lestari', 'username' => 'dewi-lestari', 'phone' => '081300000004'],
            ['name' => 'Rudi Hermawan', 'username' => 'rudi-hermawan', 'phone' => '081300000005'],
        ] as $index => $account) {
            $user = $this->seedUser(
                [$account['username'], $account['phone']],
                [
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'email' => 'wali.dev.'.($index + 1).'@example.test',
                    'phone' => $account['phone'],
                    'password' => $password,
                    'role' => Role::Wali,
                    'is_active' => true,
                    'must_change_password' => false,
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ],
            );
            $walis[] = Wali::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nama' => $account['name'],
                    'no_hp' => $account['phone'],
                    'alamat' => 'Bengkalis',
                    'pekerjaan' => 'Wiraswasta',
                ],
            );
        }

        foreach (range(1, 8) as $number) {
            $waliIndex = [0, 0, 1, 1, 2, 3, 4, 4][$number - 1];
            Santri::query()->firstOrCreate(
                ['nis' => sprintf('DEV-2026-%03d', $number)],
                [
                    'nama' => "Santri Dev {$number}",
                    'jenis_kelamin' => $number % 2 === 0 ? JenisKelamin::Perempuan : JenisKelamin::LakiLaki,
                    'tempat_lahir' => 'Bengkalis',
                    'tgl_lahir' => '2010-01-01',
                    'alamat' => 'Bengkalis',
                    'kelas_id' => $kelas[($number - 1) % 2]->id,
                    'asrama_id' => $asramas[($number - 1) % 2]->id,
                    'wali_id' => $walis[$waliIndex]->id,
                    'tgl_masuk' => '2025-07-01',
                    'status' => StatusSantri::Aktif,
                ],
            );
        }

        $exampleSantris = Santri::query()
            ->whereIn('nis', array_map(
                static fn (int $number): string => sprintf('DEV-2026-%03d', $number),
                range(1, 8),
            ))
            ->orderBy('nis')
            ->get();

        foreach ($exampleSantris->take(3) as $santri) {
            if ($santri->uangSakuTransaksis()->exists()) {
                continue;
            }

            $saldo = 0;
            foreach ([
                [TipeUangSaku::Setor, 50000],
                [TipeUangSaku::Tarik, 10000],
                [TipeUangSaku::Setor, 20000],
            ] as [$tipe, $jumlah]) {
                $saldo = $tipe === TipeUangSaku::Setor
                    ? $saldo + $jumlah
                    : $saldo - $jumlah;

                UangSakuTransaksi::query()->create([
                    'santri_id' => $santri->id,
                    'tipe' => $tipe,
                    'jumlah' => $jumlah,
                    'saldo_setelah' => $saldo,
                    'tanggal' => now()->toDateString(),
                    'keterangan' => 'Transaksi contoh data pengembangan',
                    'dicatat_oleh' => null,
                    'is_void' => false,
                ]);
            }
        }

        $jenisKegiatan = [];

        foreach ([
            [
                'nama' => 'Shalat Subuh Berjamaah',
                'kategori' => KategoriKegiatan::Ibadah,
                'hari' => [0, 1, 2, 3, 4, 5, 6],
                'jam_mulai' => '04:30:00',
                'jam_selesai' => '05:00:00',
                'wajib' => true,
            ],
            [
                'nama' => 'Tahfidz Pagi',
                'kategori' => KategoriKegiatan::Tahfidz,
                'hari' => [1, 2, 3, 4, 5],
                'jam_mulai' => '05:30:00',
                'jam_selesai' => '06:30:00',
                'wajib' => true,
            ],
            [
                'nama' => 'Belajar Malam',
                'kategori' => KategoriKegiatan::Belajar,
                'hari' => [0, 1, 2, 3, 4, 5, 6],
                'jam_mulai' => '19:30:00',
                'jam_selesai' => '21:00:00',
                'wajib' => true,
            ],
            [
                'nama' => 'Piket Asrama',
                'kategori' => KategoriKegiatan::Piket,
                'hari' => [1, 2, 3, 4, 5, 6],
                'jam_mulai' => '16:00:00',
                'jam_selesai' => '16:30:00',
                'wajib' => true,
            ],
            [
                'nama' => 'Pramuka',
                'kategori' => KategoriKegiatan::Ekskul,
                'hari' => [6],
                'jam_mulai' => '15:00:00',
                'jam_selesai' => '17:00:00',
                'wajib' => false,
            ],
        ] as $attributes) {
            $jenisKegiatan[] = JenisKegiatan::query()->firstOrCreate(
                ['nama' => $attributes['nama']],
                [...$attributes, 'is_active' => true],
            );
        }

        foreach ($exampleSantris->take(3) as $santri) {
            if ($santri->aktivitas()->exists()) {
                continue;
            }

            foreach ([0, 1, 2] as $index) {
                $kind = $jenisKegiatan[$index];
                $detail = $kind->kategori === KategoriKegiatan::Tahfidz
                    ? ['surah' => 2, 'ayat_awal' => 1, 'ayat_akhir' => 5, 'nilai' => 90]
                    : null;

                Aktivitas::query()->create([
                    'santri_id' => $santri->id,
                    'jenis_kegiatan_id' => $kind->id,
                    'tanggal' => now()->subDays(2 - $index)->toDateString(),
                    'ringkasan' => "Catatan contoh {$kind->nama}.",
                    'detail' => $detail,
                    'dicatat_oleh' => $ustadzs[0]->user_id,
                ]);
            }
        }

        foreach ($exampleSantris->take(3) as $santri) {
            foreach (range(0, 6) as $daysAgo) {
                $status = match ($daysAgo) {
                    2 => StatusKehadiran::Terlambat,
                    5 => StatusKehadiran::Alpa,
                    default => StatusKehadiran::Hadir,
                };

                Kehadiran::query()->firstOrCreate(
                    [
                        'santri_id' => $santri->id,
                        'jenis_kegiatan_id' => $jenisKegiatan[0]->id,
                        'tanggal' => now()->subDays($daysAgo)->startOfDay(),
                    ],
                    [
                        'status' => $status,
                        'menit_terlambat' => $status === StatusKehadiran::Terlambat ? 7 : 0,
                        'catatan' => 'Data contoh kehadiran pengembangan.',
                        'dicatat_oleh' => $ustadzs[0]->user_id,
                    ],
                );
            }
        }

        $recorder = User::query()->orderBy('id')->firstOrFail();
        $examplePermits = [
            [StatusPerizinan::Menunggu, 1, 2, null, null],
            [StatusPerizinan::Disetujui, 2, 3, null, null],
            [StatusPerizinan::Ditolak, -4, -3, null, null],
            [StatusPerizinan::Disetujui, 0, 1, 0, null],
            [StatusPerizinan::Disetujui, -3, -2, -3, -2],
            [StatusPerizinan::Disetujui, -5, -4, -5, -3],
            [StatusPerizinan::Dibatalkan, -7, -6, null, null],
        ];

        foreach ($examplePermits as $index => [$status, $startOffset, $returnOffset, $departureOffset, $actualOffset]) {
            $santri = $exampleSantris->get($index);

            if ($santri === null) {
                break;
            }

            $start = now()->addDays($startOffset)->toDateString();
            $plannedReturn = now()->addDays($returnOffset)->toDateString();

            Perizinan::query()->firstOrCreate(
                [
                    'santri_id' => $santri->id,
                    'alasan' => 'Data contoh perizinan pengembangan.',
                ],
                [
                    'jenis' => $index % 2 === 0 ? 'keluar' : 'pulang',
                    'tgl_mulai' => $start,
                    'tgl_rencana_kembali' => $plannedReturn,
                    'mulai_pada' => $start.' 00:00:00',
                    'selesai_pada' => $plannedReturn.' 23:59:59',
                    'realisasi' => $departureOffset === null
                        ? ($status === StatusPerizinan::Disetujui ? 'belum_berangkat' : null)
                        : ($actualOffset === null
                            ? 'sedang_izin'
                            : ($actualOffset > $returnOffset ? 'terlambat_kembali' : 'kembali')),
                    'tgl_berangkat_aktual' => $departureOffset === null
                        ? null
                        : now()->addDays($departureOffset)->startOfDay(),
                    'tgl_kembali_aktual' => $actualOffset === null
                        ? null
                        : now()->addDays($actualOffset)->startOfDay(),
                    'status' => $status,
                    'diajukan_oleh' => $recorder->id,
                    'disetujui_oleh' => in_array($status, [
                        StatusPerizinan::Disetujui,
                        StatusPerizinan::SedangIzin,
                        StatusPerizinan::Kembali,
                        StatusPerizinan::TerlambatKembali,
                    ], true) ? $recorder->id : null,
                    'catatan_keputusan' => $status === StatusPerizinan::Ditolak
                        ? 'Data contoh keputusan penolakan.'
                        : null,
                ],
            );
        }

        $jenisPelanggarans = [];
        foreach ([
            ['nama' => 'Terlambat Shalat Berjamaah', 'kategori' => KategoriPelanggaran::Ringan, 'poin' => 5],
            ['nama' => 'Tidak Mengikuti Piket Asrama', 'kategori' => KategoriPelanggaran::Ringan, 'poin' => 5],
            ['nama' => 'Tidak Membawa Perlengkapan Belajar', 'kategori' => KategoriPelanggaran::Ringan, 'poin' => 10],
            ['nama' => 'Keluar Komplek Tanpa Izin', 'kategori' => KategoriPelanggaran::Sedang, 'poin' => 25],
            ['nama' => 'Berkelahi dengan Sesama Santri', 'kategori' => KategoriPelanggaran::Berat, 'poin' => 40],
            ['nama' => 'Membawa Barang Terlarang', 'kategori' => KategoriPelanggaran::Berat, 'poin' => 50],
        ] as $jenisAttributes) {
            $jenisPelanggarans[] = JenisPelanggaran::query()->firstOrCreate(
                ['nama' => $jenisAttributes['nama']],
                [
                    'kategori' => $jenisAttributes['kategori'],
                    'poin' => $jenisAttributes['poin'],
                    'is_active' => true,
                ],
            );
        }

        foreach ([
            ['poin_min' => 25, 'tindakan_disarankan' => 'Teguran lisan dan pembinaan musyrif', 'urutan' => 1],
            ['poin_min' => 50, 'tindakan_disarankan' => 'Peringatan tertulis dan konseling kepala pengasuhan', 'urutan' => 2],
            ['poin_min' => 75, 'tindakan_disarankan' => 'Panggilan wali santri dan surat perjanjian', 'urutan' => 3],
        ] as $ambangAttributes) {
            AmbangPoin::query()->firstOrCreate(
                ['poin_min' => $ambangAttributes['poin_min']],
                [
                    'tindakan_disarankan' => $ambangAttributes['tindakan_disarankan'],
                    'urutan' => $ambangAttributes['urutan'],
                ],
            );
        }

        foreach ($exampleSantris->take(3) as $index => $santri) {
            if (! $santri->pelanggarans()->exists()) {
                $firstJenis = $jenisPelanggarans[$index % 3];
                $secondJenis = $jenisPelanggarans[3];

                $firstViolation = Pelanggaran::query()->create([
                    'santri_id' => $santri->id,
                    'jenis_pelanggaran_id' => $firstJenis->id,
                    'tanggal' => now('Asia/Jakarta')->subDays(3)->toDateString(),
                    'deskripsi' => "Contoh catatan {$firstJenis->nama}.",
                    'poin' => $firstJenis->poin,
                    'dicatat_oleh' => $ustadzs[0]->user_id,
                ]);

                Pelanggaran::query()->create([
                    'santri_id' => $santri->id,
                    'jenis_pelanggaran_id' => $secondJenis->id,
                    'tanggal' => now('Asia/Jakarta')->subDays(1)->toDateString(),
                    'deskripsi' => "Contoh catatan {$secondJenis->nama}.",
                    'poin' => $secondJenis->poin,
                    'dicatat_oleh' => $ustadzs[0]->user_id,
                ]);

                if ($index < 2 && ! $santri->pembinaans()->exists()) {
                    Pembinaan::query()->create([
                        'santri_id' => $santri->id,
                        'pelanggaran_id' => $firstViolation->id,
                        'jenis' => $index === 0 ? JenisPembinaan::Teguran : JenisPembinaan::Konseling,
                        'tanggal' => now('Asia/Jakarta')->toDateString(),
                        'catatan' => 'Catatan pembinaan contoh pengembangan.',
                        'petugas_id' => $recorder->id,
                        'status' => $index === 0 ? StatusPembinaan::Selesai : StatusPembinaan::Direncanakan,
                    ]);
                }
            }
        }

        $this->call(RaporMingguanSeeder::class);
        $this->call(WaliDev1DemoDataSeeder::class);
    }

    /**
     * @param  list<string>  $usernames
     * @param array{
     *     name:string,
     *     username:string,
     *     password:string,
     *     role:Role,
     *     is_active:bool,
     *     must_change_password:bool,
     *     failed_login_count:int,
     *     locked_until:null,
     *     email?:string,
     *     phone?:string
     * } $attributes
     */
    private function seedUser(array $usernames, array $attributes): User
    {
        $user = User::query()->whereIn('username', $usernames)->first() ?? new User;
        $user->fill($attributes);
        $user->save();

        return $user;
    }
}
