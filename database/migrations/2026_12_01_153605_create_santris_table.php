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
        Schema::create('santris', function (Blueprint $table) {
            $table->id();
            $table->string('nis')->unique();
            $table->string('nama');
            $table->string('jenis_kelamin');
            $table->string('tempat_lahir')->nullable();
            $table->date('tgl_lahir')->nullable();
            $table->text('alamat')->nullable();
            $table->foreignId('kelas_id')->index()->constrained('kelas')->restrictOnDelete();
            $table->foreignId('asrama_id')->index()->constrained('asramas')->restrictOnDelete();
            $table->foreignId('wali_id')->index()->constrained('walis')->restrictOnDelete();
            $table->date('tgl_masuk');
            $table->string('status')->default('aktif');
            $table->string('foto_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('santris');
    }
};
