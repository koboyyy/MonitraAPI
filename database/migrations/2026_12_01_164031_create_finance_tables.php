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
        Schema::create('jenis_tagihan', function (Blueprint $table): void {
            $table->id();
            $table->string('nama')->unique();
            $table->unsignedBigInteger('nominal_default');
            $table->boolean('periodik')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tagihan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->foreignId('jenis_tagihan_id')->constrained('jenis_tagihan')->restrictOnDelete();
            $table->char('periode', 7)->nullable();
            $table->unsignedBigInteger('nominal');
            $table->date('jatuh_tempo');
            $table->string('status')->default('belum');
            $table->text('keterangan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['santri_id', 'jenis_tagihan_id', 'periode']);
            $table->index(['santri_id', 'status']);
            $table->index('jatuh_tempo');
        });

        Schema::create('pembayaran', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tagihan_id')->constrained('tagihan')->restrictOnDelete();
            $table->string('no_kuitansi')->unique();
            $table->date('tgl_bayar');
            $table->unsignedBigInteger('jumlah');
            $table->string('metode');
            $table->string('bukti_path')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_void')->default(false);
            $table->text('void_reason')->nullable();
            $table->foreignId('void_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('void_at')->nullable();
            $table->timestamps();

            $table->index('tagihan_id');
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 255);
            $table->string('endpoint', 255);
            $table->unsignedSmallInteger('response_status');
            $table->longText('response_body');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'key', 'endpoint']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('pembayaran');
        Schema::dropIfExists('tagihan');
        Schema::dropIfExists('jenis_tagihan');
    }
};
