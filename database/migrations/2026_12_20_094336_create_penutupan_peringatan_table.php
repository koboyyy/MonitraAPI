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
        Schema::create('penutupan_peringatan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->restrictOnDelete();
            $table->unsignedSmallInteger('tahun_ajaran');
            $table->unsignedInteger('poin_snapshot');
            $table->foreignId('ambang_poin_id')->nullable()->constrained('ambang_poin')->nullOnDelete();
            $table->unsignedInteger('poin_min_snapshot');
            $table->text('tindakan_snapshot');
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditutup_pada');
            $table->timestamps();

            $table->unique(['santri_id', 'tahun_ajaran']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('penutupan_peringatan');
    }
};
