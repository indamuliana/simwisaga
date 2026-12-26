<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pkl_periodes')) {
            Schema::create('pkl_periodes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
                $table->string('nama');
                $table->date('tanggal_mulai_default')->nullable();
                $table->date('tanggal_selesai_default')->nullable();
                $table->unsignedTinyInteger('bobot_dudi')->default(60);
                $table->unsignedTinyInteger('bobot_sidang')->default(40);
                $table->decimal('kkm', 5, 2)->default(75.00);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pkl_dudis')) {
            Schema::create('pkl_dudis', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
                $table->string('bidang_usaha')->nullable();
                $table->text('alamat')->nullable();
                $table->string('kota')->nullable();
                $table->string('pimpinan_nama')->nullable();
                $table->string('kontak_nama')->nullable();
                $table->string('kontak_telepon', 50)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pkl_tps')) {
            Schema::create('pkl_tps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
                $table->foreignId('jurusan_id')->constrained('jurusans')->cascadeOnDelete();
                $table->string('elemen', 40);
                $table->string('kode', 20);
                $table->text('deskripsi');
                $table->unsignedSmallInteger('urutan')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['semester_id', 'jurusan_id', 'urutan'], 'pkl_tps_sem_jur_urut_idx');
            });
        }

        if (! Schema::hasTable('pkl_penempatans')) {
            Schema::create('pkl_penempatans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pkl_periode_id')->nullable()->constrained('pkl_periodes')->nullOnDelete();
                $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
                $table->foreignId('siswa_id')->constrained('siswas')->cascadeOnDelete();
                $table->foreignId('pkl_dudi_id')->constrained('pkl_dudis')->restrictOnDelete();
                $table->foreignId('pembimbing_pegawai_id')->nullable()->constrained('pegawais')->nullOnDelete();
                $table->string('pembimbing_nama_manual')->nullable();
                $table->string('instruktur_nama')->nullable();
                $table->string('instruktur_jabatan')->nullable();
                $table->date('tanggal_mulai')->nullable();
                $table->date('tanggal_selesai')->nullable();
                $table->decimal('durasi_bulan', 4, 1)->nullable();
                $table->text('catatan_instruktur')->nullable();
                $table->unsignedSmallInteger('sakit')->default(0);
                $table->unsignedSmallInteger('izin')->default(0);
                $table->unsignedSmallInteger('alpa')->default(0);
                $table->string('status', 20)->default('aktif');
                $table->timestamps();

                $table->unique(['siswa_id', 'semester_id', 'pkl_dudi_id'], 'pkl_penempatans_uniq');
            });
        }

        if (! Schema::hasTable('nilai_pkl_tps')) {
            Schema::create('nilai_pkl_tps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pkl_penempatan_id')->constrained('pkl_penempatans')->cascadeOnDelete();
                $table->foreignId('pkl_tp_id')->constrained('pkl_tps')->cascadeOnDelete();
                $table->decimal('skor', 5, 2)->nullable();
                $table->text('deskripsi')->nullable();
                $table->timestamps();

                $table->unique(['pkl_penempatan_id', 'pkl_tp_id'], 'nilai_pkl_tps_uniq');
            });
        }

        if (! Schema::hasTable('nilai_pkl_sidangs')) {
            Schema::create('nilai_pkl_sidangs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pkl_penempatan_id')->unique()->constrained('pkl_penempatans')->cascadeOnDelete();
                $table->foreignId('penguji_1_pegawai_id')->nullable()->constrained('pegawais')->nullOnDelete();
                $table->string('penguji_1_nama')->nullable();
                $table->foreignId('penguji_2_pegawai_id')->nullable()->constrained('pegawais')->nullOnDelete();
                $table->string('penguji_2_nama')->nullable();
                $table->date('tanggal_sidang')->nullable();

                // Laporan PKL (4 aspek, 1-4)
                $table->unsignedTinyInteger('lap_sistematika')->nullable();
                $table->unsignedTinyInteger('lap_isi')->nullable();
                $table->unsignedTinyInteger('lap_bahasa')->nullable();
                $table->unsignedTinyInteger('lap_kerapian')->nullable();
                $table->decimal('rata_laporan', 4, 2)->nullable();
                $table->decimal('nilai_laporan', 5, 2)->nullable();

                // Presentasi Sidang (4 aspek, 1-4)
                $table->unsignedTinyInteger('pres_penguasaan')->nullable();
                $table->unsignedTinyInteger('pres_penyampaian')->nullable();
                $table->unsignedTinyInteger('pres_media')->nullable();
                $table->unsignedTinyInteger('pres_waktu')->nullable();
                $table->decimal('rata_presentasi', 4, 2)->nullable();
                $table->decimal('nilai_presentasi', 5, 2)->nullable();

                // Sikap & Profesionalisme (3 aspek, 1-4)
                $table->unsignedTinyInteger('sikap_etika')->nullable();
                $table->unsignedTinyInteger('sikap_penampilan')->nullable();
                $table->unsignedTinyInteger('sikap_tanggung_jawab')->nullable();
                $table->decimal('rata_sikap', 4, 2)->nullable();
                $table->decimal('nilai_sikap', 5, 2)->nullable();

                // Tanya Jawab (3 aspek, 1-4)
                $table->unsignedTinyInteger('tj_ketepatan')->nullable();
                $table->unsignedTinyInteger('tj_sikap')->nullable();
                $table->unsignedTinyInteger('tj_argumentasi')->nullable();
                $table->decimal('rata_tanya_jawab', 4, 2)->nullable();
                $table->decimal('nilai_tanya_jawab', 5, 2)->nullable();

                $table->decimal('nilai_sidang', 5, 2)->nullable();
                $table->text('catatan_sidang')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('nilai_pkl_akhirs')) {
            Schema::create('nilai_pkl_akhirs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pkl_penempatan_id')->unique()->constrained('pkl_penempatans')->cascadeOnDelete();
                $table->foreignId('siswa_id')->constrained('siswas')->cascadeOnDelete();
                $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
                $table->decimal('nilai_dudi', 5, 2)->nullable();
                $table->decimal('nilai_sidang', 5, 2)->nullable();
                $table->decimal('nilai_akhir', 5, 2)->nullable();
                $table->string('predikat', 50)->nullable();
                $table->string('status', 30)->default('belum_lengkap');
                $table->text('deskripsi_tertinggi')->nullable();
                $table->text('deskripsi_terendah')->nullable();
                $table->text('deskripsi_manual')->nullable();
                $table->timestamps();

                $table->index(['siswa_id', 'semester_id'], 'nilai_pkl_akhirs_siswa_sem_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nilai_pkl_akhirs');
        Schema::dropIfExists('nilai_pkl_sidangs');
        Schema::dropIfExists('nilai_pkl_tps');
        Schema::dropIfExists('pkl_penempatans');
        Schema::dropIfExists('pkl_tps');
        Schema::dropIfExists('pkl_dudis');
        Schema::dropIfExists('pkl_periodes');
    }
};
