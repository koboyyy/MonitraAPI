<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran_qris', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tagihan_id')->constrained('tagihan')->restrictOnDelete();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('reference')->unique();
            $table->unsignedBigInteger('jumlah');
            $table->string('status')->default('pending');
            $table->text('qr_payload');
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('pembayaran_id')->nullable()->unique()->constrained('pembayaran')->nullOnDelete();
            $table->timestamps();

            $table->index(['tagihan_id', 'status']);
            $table->index(['santri_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran_qris');
    }
};
