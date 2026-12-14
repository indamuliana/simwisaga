<?php

namespace App\Console\Commands;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Ekstrakurikuler\Services\UpdSenbudMasterImportService;
use Illuminate\Console\Command;

class SyncUpdSenbudMapilCommand extends Command
{
    protected $signature = 'siwaraga:sync-upd-senbud
        {file? : Path ke file CSV/Excel master gabungan (default: database/seeders/data/upd_senbud_mapil_2026_2027.csv)}
        {--semester-id= : ID semester target (default: semester aktif)}
        {--clean-dummy : Bersihkan data dummy UPD/Senbud/Mapil Test sebelum sinkronisasi}
        {--replace-choices : Tandai UPD lama yang tidak ada di file sebagai pindah dan sinkronkan ulang pilihan Mapil}
        {--no-upd : Lewati sinkronisasi UPD}
        {--no-senbud : Lewati sinkronisasi Seni Budaya}
        {--no-mapil : Lewati sinkronisasi Mapel Pilihan}
        {--no-pramuka : Lewati auto-enroll Pramuka (Wajib) Kelas X}
        {--dry-run : Hanya validasi dan tampilkan pratinjau tanpa menulis ke database}';

    protected $description = 'Sinkronisasi data UPD, nilai STS/SAS, Seni Budaya, Mapel Pilihan, dan Pramuka Kelas X dari CSV/Excel secara idempoten.';

    public function handle(UpdSenbudMasterImportService $importService): int
    {
        $filePath = $this->argument('file')
            ?: database_path('seeders/data/upd_senbud_mapil_2026_2027.csv');

        if (!file_exists($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");
            return self::FAILURE;
        }

        $semesterId = $this->option('semester-id');
        $semester = $semesterId
            ? Semester::with('tahunAjaran')->find($semesterId)
            : Semester::with('tahunAjaran')->where('is_active', true)->first();

        if (!$semester) {
            $this->error('Semester target tidak ditemukan atau belum ada semester aktif.');
            return self::FAILURE;
        }

        $this->info("Target Semester: {$semester->id} (" . ucfirst($semester->semester) . " {$semester->tahunAjaran?->nama})");
        $this->info("Sumber File: {$filePath}");

        $preview = $importService->parseAndPreview($filePath, $semester->id);
        $s = $preview['summary'];

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Baris Terbaca', $s['total_rows']],
                ['Siswa Cocok di DB', $s['matched_students']],
                ['Baris Error', $s['error_count']],
                ['Baris Warning', $s['warning_count']],
                ['Entri UPD Pilihan', $s['upd_entries']],
                ['Nilai STS Terbaca', $s['sts_count']],
                ['Nilai SAS Terbaca', $s['sas_count']],
                ['Entri Seni Budaya', $s['senbud_entries']],
                ['Entri Mapel Pilihan', $s['mapil_entries']],
                ['Siswa Aktif X/XI Belum di File', $s['missing_active_x_xi_count']],
            ]
        );

        foreach ($preview['rows'] as $row) {
            if (!$row['is_valid']) {
                $this->error("Baris {$row['row_num']} ({$row['nis']} {$row['nama_file']}): " . implode(' | ', $row['errors']));
            } elseif (!empty($row['warnings'])) {
                $this->warn("Baris {$row['row_num']} ({$row['nis']} {$row['nama_db']}): " . implode(' | ', $row['warnings']));
            }
        }

        if (!empty($preview['missing_active_x_xi'])) {
            $this->warn('Daftar siswa aktif X/XI di DB yang tidak ada di CSV:');
            $this->table(
                ['NIPD/NIS', 'Nama', 'Rombel', 'Tingkat'],
                array_map(fn($m) => [$m['nipd'], $m['nama'], $m['rombel'], $m['tingkat']], $preview['missing_active_x_xi'])
            );
        }

        if ($this->option('dry-run')) {
            $this->info('Mode --dry-run selesai. Tidak ada perubahan yang ditulis ke database.');
            return self::SUCCESS;
        }

        $result = $importService->commitImport($preview, $semester->id, [
            'sync_upd' => !$this->option('no-upd'),
            'sync_senbud' => !$this->option('no-senbud'),
            'sync_mapil' => !$this->option('no-mapil'),
            'auto_enroll_pramuka' => !$this->option('no-pramuka'),
            'replace_student_choices' => (bool) $this->option('replace-choices'),
            'clean_dummy' => (bool) $this->option('clean-dummy'),
        ]);

        if (!empty($result['cleaned'])) {
            $this->info('Pembersihan data dummy selesai: ' . json_encode($result['cleaned']));
        }

        $this->table(
            ['Hasil Sinkronisasi', 'Jumlah'],
            [
                ['Siswa Diproses', $result['students_processed']],
                ['Keanggotaan UPD Pilihan Disinkronkan', $result['upd_memberships_synced']],
                ['Nilai STS 1 UPD Disimpan', $result['upd_sts_saved']],
                ['Nilai SAS UPD Disimpan', $result['upd_sas_saved']],
                ['Keanggotaan Seni Budaya Disinkronkan', $result['senbud_synced']],
                ['Keanggotaan Mapel Pilihan Disinkronkan', $result['mapil_synced']],
                ['Siswa X Auto-Enroll Pramuka Wajib', $result['pramuka_enrolled']],
            ]
        );

        $this->info('Sinkronisasi UPD, Seni Budaya, dan Mapel Pilihan selesai.');

        return self::SUCCESS;
    }
}
