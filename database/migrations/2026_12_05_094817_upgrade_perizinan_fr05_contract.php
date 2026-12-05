<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perizinan', function (Blueprint $table): void {
            $table->dateTime('mulai_pada')->nullable()->after('alasan');
            $table->dateTime('selesai_pada')->nullable()->after('mulai_pada');
            $table->string('realisasi')->nullable()->after('status');
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete()->after('diajukan_oleh');
            $table->dateTime('diputuskan_pada')->nullable()->after('diputuskan_oleh');
            $table->text('lampiran_path')->nullable()->after('catatan_keputusan');
            $table->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->nullOnDelete()->after('lampiran_path');
            $table->dateTime('dibatalkan_pada')->nullable()->after('dibatalkan_oleh');
            $table->text('alasan_pembatalan')->nullable()->after('dibatalkan_pada');
            $table->index(['santri_id', 'mulai_pada', 'selesai_pada'], 'perizinan_santri_rentang_index');
        });

        Schema::table('kehadiran', function (Blueprint $table): void {
            $table->foreignId('perizinan_id')->nullable()->constrained('perizinan')->nullOnDelete()->after('dicatat_oleh');
            $table->index('perizinan_id');
        });

        foreach (DB::table('perizinan')->get() as $permit) {
            $status = match ($permit->status) {
                'diajukan' => 'menunggu',
                'sedang_izin', 'kembali', 'terlambat_kembali' => 'disetujui',
                default => $permit->status,
            };
            $realisasi = match ($permit->status) {
                'sedang_izin' => 'sedang_izin',
                'kembali' => 'kembali',
                'terlambat_kembali' => 'terlambat_kembali',
                'disetujui' => 'belum_berangkat',
                default => null,
            };

            DB::table('perizinan')->where('id', $permit->id)->update([
                'mulai_pada' => $permit->tgl_mulai.' 00:00:00',
                'selesai_pada' => $permit->tgl_rencana_kembali.' 23:59:59',
                'status' => $status,
                'realisasi' => $realisasi,
                'diputuskan_oleh' => $permit->disetujui_oleh,
                'diputuskan_pada' => $permit->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('kehadiran', function (Blueprint $table): void {
            $table->dropForeign(['perizinan_id']);
            $table->dropIndex(['perizinan_id']);
            $table->dropColumn('perizinan_id');
        });

        Schema::table('perizinan', function (Blueprint $table): void {
            $table->dropIndex('perizinan_santri_rentang_index');
            $table->dropForeign(['diputuskan_oleh']);
            $table->dropForeign(['dibatalkan_oleh']);
            $table->dropColumn([
                'mulai_pada',
                'selesai_pada',
                'realisasi',
                'diputuskan_oleh',
                'diputuskan_pada',
                'lampiran_path',
                'dibatalkan_oleh',
                'dibatalkan_pada',
                'alasan_pembatalan',
            ]);
        });
    }
};
