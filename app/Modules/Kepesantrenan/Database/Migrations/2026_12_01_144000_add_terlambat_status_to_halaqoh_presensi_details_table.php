<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('pesantren_halaqoh_presensi_details', function (Blueprint $table) {
                $table->string('status', 5)->default('H')->change();
            });
        } else {
            DB::statement("ALTER TABLE pesantren_halaqoh_presensi_details MODIFY COLUMN status ENUM('H', 'T', 'I', 'S', 'A') NOT NULL DEFAULT 'H'");
        }
    }

    public function down(): void
    {
        DB::table('pesantren_halaqoh_presensi_details')
            ->where('status', 'T')
            ->update(['status' => 'H']);

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('pesantren_halaqoh_presensi_details', function (Blueprint $table) {
                $table->enum('status', ['H', 'S', 'I', 'A'])->default('H')->change();
            });
        } else {
            DB::statement("ALTER TABLE pesantren_halaqoh_presensi_details MODIFY COLUMN status ENUM('H', 'S', 'I', 'A') NOT NULL DEFAULT 'H'");
        }
    }
};
