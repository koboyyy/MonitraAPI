<?php

namespace Database\Seeders;

use App\Enums\KategoriKegiatan;
use App\Enums\KategoriPelanggaran;
use App\Enums\MetodePembayaran;
use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeUangSaku;
use App\Models\AmbangPoin;
use App\Models\Asrama;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PerfSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now('Asia/Jakarta');
        $todayStr = $now->toDateString();
        $timestamp = $now->format('Y-m-d H:i:s');
        $passwordHash = Hash::make('Password123!');

        $pimpinan = User::query()->create([
            'name' => 'Pimpinan Perf',
            'username' => 'perf-pimpinan',
            'password' => $passwordHash,
            'role' => Role::Pimpinan,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $ustadzUser = User::query()->create([
            'name' => 'Ustadz Perf',
            'username' => 'perf-ustadz',
            'password' => $passwordHash,
            'role' => Role::Ustadz,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $ustadz = Ustadz::query()->create([
            'user_id' => $ustadzUser->id,
            'nama' => 'Ustadz Perf',
            'no_hp' => '081200000001',
            'jabatan' => 'Musyrif',
        ]);

        $waliUser = User::query()->create([
            'name' => 'Wali Perf',
            'username' => 'perf-wali',
            'password' => $passwordHash,
            'role' => Role::Wali,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $wali = Wali::query()->create([
            'user_id' => $waliUser->id,
            'nama' => 'Wali Perf',
            'no_hp' => '081200000002',
            'alamat' => 'Bengkalis',
            'pekerjaan' => 'Wiraswasta',
        ]);

        $kelasIds = [];
        for ($i = 1; $i <= 20; $i++) {
            $kelas = Kelas::query()->create([
                'nama' => "Perf Kelas {$i}",
                'tingkat' => (string) (($i % 3) + 1),
            ]);
            $kelasIds[] = $kelas->id;
        }
        $ustadz->kelas()->attach($kelasIds[0]);

        $asramaIds = [];
        for ($i = 1; $i <= 10; $i++) {
            $asrama = Asrama::query()->create([
                'nama' => "Perf Asrama {$i}",
                'kapasitas' => 120,
                'musyrif_id' => $i === 1 ? $ustadz->id : null,
            ]);
            $asramaIds[] = $asrama->id;
        }

        DB::transaction(function () use ($kelasIds, $asramaIds, $wali, $todayStr, $timestamp): void {
            $santriRows = [];
            for ($i = 1; $i <= 1000; $i++) {
                $santriRows[] = [
                    'nis' => sprintf('PERF%05d', $i),
                    'nama' => "Santri Perf {$i}",
                    'jenis_kelamin' => $i % 2 === 0 ? 'L' : 'P',
                    'tempat_lahir' => 'Bengkalis',
                    'tgl_lahir' => '2010-01-01 00:00:00',
                    'alamat' => 'Bengkalis',
                    'kelas_id' => $kelasIds[($i - 1) % 20],
                    'asrama_id' => $asramaIds[($i - 1) % 10],
                    'wali_id' => $wali->id,
                    'tgl_masuk' => $todayStr.' 00:00:00',
                    'status' => StatusSantri::Aktif->value,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            foreach (array_chunk($santriRows, 100) as $chunk) {
                DB::table('santris')->insert($chunk);
            }
        });

        $santriIds = Santri::query()->orderBy('id')->pluck('id')->all();

        $kegiatanIds = [];
        for ($k = 1; $k <= 5; $k++) {
            $kegiatan = JenisKegiatan::query()->create([
                'nama' => "Perf Kegiatan {$k}",
                'kategori' => KategoriKegiatan::Belajar,
                'hari' => [0, 1, 2, 3, 4, 5, 6],
                'jam_mulai' => sprintf('%02d:00:00', 6 + $k),
                'jam_selesai' => sprintf('%02d:00:00', 7 + $k),
                'wajib' => true,
                'is_active' => true,
            ]);
            $kegiatanIds[] = $kegiatan->id;
        }

        // 1,000 santri * 5 kegiatan * 21 hari = 105,000 rows
        $statuses = [
            StatusKehadiran::Hadir->value,
            StatusKehadiran::Hadir->value,
            StatusKehadiran::Hadir->value,
            StatusKehadiran::Terlambat->value,
            StatusKehadiran::Alpa->value,
        ];

        DB::transaction(function () use ($santriIds, $kegiatanIds, $statuses, $now, $pimpinan, $timestamp): void {
            $buffer = [];

            for ($dayOffset = 0; $dayOffset < 21; $dayOffset++) {
                $date = $now->copy()->subDays($dayOffset)->toDateString().' 00:00:00';

                foreach ($kegiatanIds as $kIdx => $kegiatanId) {
                    foreach ($santriIds as $sIdx => $santriId) {
                        $status = $statuses[($sIdx + $kIdx + $dayOffset) % 5];
                        $buffer[] = [
                            'santri_id' => $santriId,
                            'jenis_kegiatan_id' => $kegiatanId,
                            'tanggal' => $date,
                            'status' => $status,
                            'menit_terlambat' => $status === StatusKehadiran::Terlambat->value ? 5 : 0,
                            'catatan' => null,
                            'dicatat_oleh' => $pimpinan->id,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ];

                        if (count($buffer) === 100) {
                            DB::table('kehadiran')->insert($buffer);
                            $buffer = [];
                        }
                    }
                }
            }

            if ($buffer !== []) {
                DB::table('kehadiran')->insert($buffer);
            }
        });

        AmbangPoin::query()->create([
            'poin_min' => 20,
            'tindakan_disarankan' => 'Pemanggilan Wali',
            'urutan' => 1,
        ]);

        $jenisPelanggaran = JenisPelanggaran::query()->create([
            'nama' => 'Perf Pelanggaran',
            'kategori' => KategoriPelanggaran::Sedang,
            'poin' => 25,
            'is_active' => true,
        ]);

        $jenisTagihan = JenisTagihan::query()->create([
            'nama' => 'Perf SPP',
            'nominal_default' => 500000,
            'periodik' => true,
            'is_active' => true,
        ]);

        DB::transaction(function () use ($santriIds, $jenisPelanggaran, $jenisTagihan, $pimpinan, $now, $timestamp): void {
            $pelanggaranRows = [];
            $tagihanRows = [];
            $uangSakuRows = [];
            $perizinanRows = [];

            foreach (array_slice($santriIds, 0, 200) as $idx => $santriId) {
                $pelanggaranRows[] = [
                    'santri_id' => $santriId,
                    'jenis_pelanggaran_id' => $jenisPelanggaran->id,
                    'tanggal' => $now->toDateString().' 00:00:00',
                    'deskripsi' => 'Pelanggaran perf',
                    'poin' => 25,
                    'dicatat_oleh' => $pimpinan->id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                $tagihanRows[] = [
                    'santri_id' => $santriId,
                    'jenis_tagihan_id' => $jenisTagihan->id,
                    'periode' => $now->format('Y-m'),
                    'nominal' => 500000,
                    'jatuh_tempo' => $now->copy()->subDays(2)->toDateString().' 00:00:00',
                    'status' => StatusTagihan::Belum->value,
                    'keterangan' => null,
                    'dibuat_oleh' => $pimpinan->id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                $uangSakuRows[] = [
                    'santri_id' => $santriId,
                    'tipe' => TipeUangSaku::Setor->value,
                    'jumlah' => 100000,
                    'saldo_setelah' => 100000,
                    'tanggal' => $now->toDateString().' 00:00:00',
                    'keterangan' => 'Setoran awal',
                    'dicatat_oleh' => $pimpinan->id,
                    'is_void' => false,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                if ($idx < 50) {
                    $perizinanRows[] = [
                        'santri_id' => $santriId,
                        'jenis' => 'keluar',
                        'alasan' => 'Keperluan keluarga',
                        'tgl_mulai' => $now->copy()->subDays(3)->toDateString().' 00:00:00',
                        'tgl_rencana_kembali' => $now->copy()->subDay()->toDateString().' 00:00:00',
                        'status' => StatusPerizinan::SedangIzin->value,
                        'diajukan_oleh' => $pimpinan->id,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }

            foreach (array_chunk($pelanggaranRows, 100) as $chunk) {
                DB::table('pelanggaran')->insert($chunk);
            }
            foreach (array_chunk($tagihanRows, 100) as $chunk) {
                DB::table('tagihan')->insert($chunk);
            }
            foreach (array_chunk($uangSakuRows, 100) as $chunk) {
                DB::table('uang_saku_transaksi')->insert($chunk);
            }
            foreach (array_chunk($perizinanRows, 100) as $chunk) {
                DB::table('perizinan')->insert($chunk);
            }
        });

        $tagihanIds = DB::table('tagihan')->orderBy('id')->limit(100)->pluck('id')->all();
        DB::transaction(function () use ($tagihanIds, $pimpinan, $now, $timestamp): void {
            $pembayaranRows = [];
            foreach ($tagihanIds as $idx => $tagihanId) {
                $pembayaranRows[] = [
                    'tagihan_id' => $tagihanId,
                    'no_kuitansi' => sprintf('KW/%s/%04d', $now->format('Ym'), $idx + 1),
                    'tgl_bayar' => $now->toDateString().' 00:00:00',
                    'jumlah' => 250000,
                    'metode' => MetodePembayaran::Tunai->value,
                    'dicatat_oleh' => $pimpinan->id,
                    'is_void' => false,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
            DB::table('pembayaran')->insert($pembayaranRows);
        });
    }
}
