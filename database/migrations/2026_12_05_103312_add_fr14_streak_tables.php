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
        Schema::table('jenis_kegiatan', function (Blueprint $table) {
            $table->string('kode_sistem')->nullable()->unique()->after('is_active');
        });

        Schema::create('streak_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->unique()->constrained('santris')->cascadeOnDelete();
            $table->unsignedInteger('streak_sekarang')->default(0);
            $table->unsignedInteger('streak_terpanjang')->default(0);
            $table->date('tanggal_mulai_streak')->nullable();
            $table->date('terakhir_terpenuhi')->nullable();
            $table->string('status', 30)->default('belum_mulai');
            $table->date('dihitung_sampai')->nullable();
            $table->timestamps();
        });

        Schema::create('lencana_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->cascadeOnDelete();
            $table->unsignedSmallInteger('ambang');
            $table->date('diraih_pada');
            $table->timestamps();
            $table->unique(['santri_id', 'ambang']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lencana_santri');
        Schema::dropIfExists('streak_santri');

        Schema::table('jenis_kegiatan', function (Blueprint $table) {
            $table->dropUnique(['kode_sistem']);
            $table->dropColumn('kode_sistem');
        });
    }
};
