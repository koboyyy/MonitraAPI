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
        Schema::create('kehadiran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->foreignId('jenis_kegiatan_id')->constrained('jenis_kegiatan')->restrictOnDelete();
            $table->date('tanggal');
            $table->string('status', 20);
            $table->unsignedInteger('menit_terlambat')->default(0);
            $table->text('catatan')->nullable();
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->unique(['santri_id', 'jenis_kegiatan_id', 'tanggal']);
            $table->index(['santri_id', 'tanggal']);
            $table->index(['jenis_kegiatan_id', 'tanggal']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kehadiran');
    }
};
