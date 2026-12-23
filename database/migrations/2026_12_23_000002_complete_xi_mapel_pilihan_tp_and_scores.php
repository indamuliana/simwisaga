<?php

use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Penilaian\Services\MapelPilihanScoreService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('mapel_pilihans')
            || ! Schema::hasTable('mapel_pilihan_tps')
            || ! Schema::hasTable('mapel_pilihan_anggotas')
            || ! Schema::hasTable('semesters')
        ) {
            return;
        }

        $ta = TahunAjaran::where('nama', '2026/2027')->first()
            ?? TahunAjaran::where('is_active', true)->first();

        if (! $ta) {
            return;
        }

        $sem1 = Semester::where('tahun_ajaran_id', $ta->id)
            ->where('semester', 'ganjil')
            ->first();

        if (! $sem1) {
            return;
        }

        app(MapelPilihanScoreService::class)->syncAndCompleteSemester1($sem1);
    }

    public function down(): void
    {
        // Data completion migration is non-destructive and intentionally kept.
    }
};
