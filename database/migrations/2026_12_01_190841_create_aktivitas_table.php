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
        Schema::create('aktivitas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris');
            $table->foreignId('jenis_kegiatan_id')->constrained('jenis_kegiatan');
            $table->date('tanggal');
            $table->text('ringkasan');
            $table->json('detail')->nullable();
            $table->foreignId('dicatat_oleh')->constrained('users');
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
        Schema::dropIfExists('aktivitas');
    }
};
