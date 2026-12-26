<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nilai_pkl_sidangs')) {
            return;
        }

        if (Schema::hasColumn('nilai_pkl_sidangs', 'pres_penyampaian')) {
            Schema::table('nilai_pkl_sidangs', function (Blueprint $table) {
                $table->dropColumn('pres_penyampaian');
            });
        }

        Schema::table('nilai_pkl_sidangs', function (Blueprint $table) {
            foreach ([
                'lap_sistematika', 'lap_isi', 'lap_bahasa', 'lap_kerapian',
                'pres_media', 'pres_penguasaan', 'pres_waktu',
                'sikap_etika', 'sikap_penampilan', 'sikap_tanggung_jawab',
                'tj_ketepatan', 'tj_sikap', 'tj_argumentasi',
            ] as $col) {
                if (Schema::hasColumn('nilai_pkl_sidangs', $col)) {
                    $table->decimal($col, 5, 2)->nullable()->change();
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nilai_pkl_sidangs')) {
            return;
        }

        if (! Schema::hasColumn('nilai_pkl_sidangs', 'pres_penyampaian')) {
            Schema::table('nilai_pkl_sidangs', function (Blueprint $table) {
                $table->unsignedTinyInteger('pres_penyampaian')->nullable()->after('pres_penguasaan');
            });
        }
    }
};
