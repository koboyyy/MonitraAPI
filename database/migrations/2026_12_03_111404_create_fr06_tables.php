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
        Schema::create('jenis_pelanggaran', function (Blueprint $table): void {
            $table->id();
            $table->string('nama')->unique();
            $table->string('kategori');
            $table->unsignedInteger('poin');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pelanggaran', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->foreignId('jenis_pelanggaran_id')->constrained('jenis_pelanggaran')->restrictOnDelete();
            $table->date('tanggal');
            $table->text('deskripsi');
            $table->unsignedInteger('poin');
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['santri_id', 'tanggal']);
        });

        Schema::create('ambang_poin', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('poin_min')->unique();
            $table->text('tindakan_disarankan');
            $table->unsignedInteger('urutan');
            $table->timestamps();
        });

        Schema::create('pembinaan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->foreignId('pelanggaran_id')->nullable()->constrained('pelanggaran')->restrictOnDelete();
            $table->string('jenis');
            $table->date('tanggal');
            $table->text('catatan')->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('direncanakan');
            $table->timestamps();

            $table->index(['santri_id', 'tanggal']);
            $table->index('pelanggaran_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pembinaan');
        Schema::dropIfExists('ambang_poin');
        Schema::dropIfExists('pelanggaran');
        Schema::dropIfExists('jenis_pelanggaran');
    }
};
