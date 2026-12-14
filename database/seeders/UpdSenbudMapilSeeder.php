<?php

namespace Database\Seeders;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Ekstrakurikuler\Services\UpdSenbudMasterImportService;
use Illuminate\Database\Seeder;

class UpdSenbudMapilSeeder extends Seeder
{
    public function run(): void
    {
        $semester = Semester::where('is_active', true)->first() ?? Semester::latest('id')->first();
        if (!$semester) {
            $this->command?->warn('Tidak ada semester tersedia untuk UpdSenbudMapilSeeder.');
            return;
        }

        $filePath = database_path('seeders/data/upd_senbud_mapil_2026_2027.csv');
        if (!file_exists($filePath)) {
            $this->command?->error("File CSV tidak ditemukan: {$filePath}");
            return;
        }

        $service = app(UpdSenbudMasterImportService::class);
        $preview = $service->parseAndPreview($filePath, $semester->id);
        $result = $service->commitImport($preview, $semester->id, [
            'sync_upd' => true,
            'sync_senbud' => true,
            'sync_mapil' => true,
            'auto_enroll_pramuka' => true,
            'replace_student_choices' => true,
            'clean_dummy' => true,
        ]);

        $this->command?->info(
            "UpdSenbudMapilSeeder selesai: {$result['students_processed']} siswa, "
            . "{$result['upd_memberships_synced']} UPD pilihan, "
            . "{$result['senbud_synced']} Seni Budaya, "
            . "{$result['mapil_synced']} Mapel Pilihan, "
            . "{$result['pramuka_enrolled']} Pramuka X."
        );
    }
}
