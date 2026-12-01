<?php

namespace Database\Seeders;

use App\Enums\JenisKelamin;
use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Enums\StatusSantri;
use App\Enums\TipeUangSaku;
use App\Models\Aktivitas;
use App\Models\Asrama;
use App\Models\JenisKegiatan;
use App\Models\JenisTagihan;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DevelopmentDataSeeder extends Seeder
{
    public function run(): void
    {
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

        foreach (range(1, 3) as $number) {
            $phone = sprintf('08120000000%d', $number);
            $user = User::query()->firstOrCreate(
                ['username' => $phone],
                [
                    'name' => "Ustadz Dev {$number}",
                    'phone' => $phone,
                    'password' => Str::random(32),
                    'role' => Role::Ustadz,
                    'is_active' => true,
                    'must_change_password' => true,
                ],
            );
            $ustadzs[] = Ustadz::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['nama' => "Ustadz Dev {$number}", 'no_hp' => $phone, 'jabatan' => 'Musyrif'],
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

        foreach (range(1, 5) as $number) {
            $phone = sprintf('08130000000%d', $number);
            $user = User::query()->firstOrCreate(
                ['username' => $phone],
                [
                    'name' => "Wali Dev {$number}",
                    'phone' => $phone,
                    'password' => Str::random(32),
                    'role' => Role::Wali,
                    'is_active' => true,
                    'must_change_password' => true,
                ],
            );
            $walis[] = Wali::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'nama' => "Wali Dev {$number}",
                    'no_hp' => $phone,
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

        foreach (Santri::query()->orderBy('id')->limit(3)->get() as $santri) {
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

        foreach (Santri::query()->orderBy('id')->limit(3)->get() as $santri) {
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
    }
}
