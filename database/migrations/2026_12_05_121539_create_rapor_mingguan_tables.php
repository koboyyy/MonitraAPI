<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rapor_mingguan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->cascadeOnDelete();
            $table->date('periode_mulai');
            $table->date('periode_selesai');
            $table->dateTime('dijadwalkan_pada');
            $table->string('status', 20)->default('draf');
            $table->text('catatan_ustadz')->nullable();
            $table->foreignId('catatan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data')->nullable();
            $table->unsignedTinyInteger('versi_skema')->default(1);
            $table->dateTime('dikirim_pada')->nullable();
            $table->foreignId('dikirim_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('notifikasi_id')->nullable()->constrained('notifikasi')->nullOnDelete();
            $table->timestamps();

            $table->unique(['santri_id', 'periode_selesai']);
        });

        Schema::create('pengaturan', function (Blueprint $table) {
            $table->id();
            $table->string('kunci')->unique();
            $table->json('nilai');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengaturan');
        Schema::dropIfExists('rapor_mingguan');
    }
};
