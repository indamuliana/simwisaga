<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesantren_sholat_presensis', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->string('waktu_sholat', 20)->default('tahajud'); // tahajud, maghrib, isya
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tanggal', 'waktu_sholat'], 'sholat_presensi_unique');
        });

        Schema::create('pesantren_sholat_presensi_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presensi_id')->constrained('pesantren_sholat_presensis')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('siswas')->cascadeOnDelete();
            $table->enum('status', ['H', 'T', 'S', 'I', 'A'])->default('H');
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->unique(['presensi_id', 'siswa_id'], 'sholat_presensi_detail_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesantren_sholat_presensi_details');
        Schema::dropIfExists('pesantren_sholat_presensis');
    }
};
