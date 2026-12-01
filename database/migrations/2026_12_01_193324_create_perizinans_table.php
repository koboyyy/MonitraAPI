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
        Schema::create('perizinan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->string('jenis');
            $table->text('alasan');
            $table->date('tgl_mulai');
            $table->date('tgl_rencana_kembali');
            $table->dateTime('tgl_berangkat_aktual')->nullable();
            $table->dateTime('tgl_kembali_aktual')->nullable();
            $table->string('status');
            $table->foreignId('diajukan_oleh')->constrained('users')->restrictOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan_keputusan')->nullable();
            $table->index(['santri_id', 'status']);
            $table->index('status');
            $table->index(['tgl_mulai', 'tgl_rencana_kembali']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('perizinan');
    }
};
