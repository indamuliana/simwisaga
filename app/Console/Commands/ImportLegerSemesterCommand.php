<?php

namespace App\Console\Commands;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Penilaian\Services\LegerSemesterExcelImportService;
use Illuminate\Console\Command;

class ImportLegerSemesterCommand extends Command
{
    protected $signature = 'siwaraga:import-leger-sem1 {file : Path absolut file Excel (.xlsx) atau CSV (.csv) leger} {--tingkat= : Tingkat target (X atau XI), wajib diisi bila file berupa .csv} {--only=all : Fokus impor (all atau senbud)} {--skip-mapil : Lewati pembaruan Mapel Pilihan agar data DB tetap utuh} {--sync-upd : Daftarkan anggota UPD/Pramuka & salin predikat STS bila SAS kosong} {--commit : Simpan ke database (default: dry-run)}';

    protected $description = 'Impor bertahap & idempoten leger Excel/CSV Semester 1 (Kelas X & XI) ke database SIRAGA.';

    public function handle(LegerSemesterExcelImportService $importer): int
    {
        $file = (string) $this->argument('file');
        $tingkat = $this->option('tingkat') ? strtoupper(trim((string) $this->option('tingkat'))) : null;
        $only = $this->option('only') ? strtolower(trim((string) $this->option('only'))) : 'all';
        $skipMapil = (bool) $this->option('skip-mapil');
        $syncUpd = (bool) $this->option('sync-upd');
        $commit = (bool) $this->option('commit');

        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'csv' && ! in_array($tingkat, ['X', 'XI'], true)) {
            $this->error('Untuk file .csv, wajib sertakan --tingkat=X atau --tingkat=XI.');
            return self::FAILURE;
        }

        if (! in_array($only, ['all', 'senbud'], true)) {
            $this->error("Opsi --only harus 'all' atau 'senbud'.");
            return self::FAILURE;
        }

        $ta = TahunAjaran::where('nama', '2026/2027')->first()
            ?? TahunAjaran::where('is_active', true)->first();
        $sem = $ta
            ? Semester::where('tahun_ajaran_id', $ta->id)->where('semester', 'ganjil')->first()
            : Semester::where('is_active', true)->first();

        if (! $sem) {
            $this->error('Semester Ganjil aktif tidak ditemukan.');
            return self::FAILURE;
        }

        $label = $commit ? 'COMMIT (SIMPAN KE DB)' : 'DRY-RUN (AUDIT SAJA)';
        $this->info("=== Impor Leger Semester 1 [{$label}] ===");
        $this->line("File: {$file}");
        $this->line("Semester: #{$sem->id} ({$sem->semester}, TA {$ta?->nama}) | Mode: {$only}");

        $res = $importer->import($file, $sem, $commit, $tingkat, $only, $skipMapil, $syncUpd);
        $s = $res['stats'];

        $this->newLine();
        $this->info("Siswa cocok: Kelas X = {$s['students_matched']['X']}, Kelas XI = {$s['students_matched']['XI']}");
        $this->line('Siswa nonaktif/pindah dilewati: ' . count($s['students_skipped_inactive']));
        foreach ($s['students_skipped_inactive'] as $sk) {
            $this->line("  - [{$sk['sheet']}] {$sk['nis']} {$sk['nama']} (status={$sk['status']})");
        }
        $this->line('Siswa tidak ditemukan: ' . count($s['students_not_found']));
        foreach ($s['students_not_found'] as $nf) {
            $this->warn("  - [{$nf['sheet']} R{$nf['row']}] {$nf['nis']} {$nf['nama']}");
        }

        $this->newLine();
        $this->info('Ringkasan Penyimpanan:');
        $this->line("  TP di-upsert: {$s['tps_upserted']} (sintetis tanpa teks: {$s['tps_synthetic_created']})");
        $this->line("  Formatif reguler: {$s['formatif_saved']} | AH: {$s['ah_saved']} | NH: {$s['nh_saved']} | Sumatif: {$s['sumatif_saved']} | NilaiAkhir: {$s['nilai_akhir_saved']}");
        $this->line("  Mapil formatif: {$s['mapil_formatif_saved']} | Sumatif: {$s['mapil_sumatif_saved']} | NilaiAkhir: {$s['mapil_akhir_saved']}");
        $this->line("  Seni Budaya diperbarui: {$s['senbud_updated']}");
        $this->line("  Ekstrakurikuler SAS diperbarui: {$s['ekskul_sas_updated']} (anggota baru didaftarkan: {$s['ekskul_enrolled']})");

        if (! empty($s['subject_summary'])) {
            $this->newLine();
            $rows = [];
            ksort($s['subject_summary']);
            foreach ($s['subject_summary'] as $key => $info) {
                $rows[] = [$key, $info['students'], $info['sts_filled'], $info['sas_filled'], $info['na_sem_computed'], $info['tp_9m1'], $info['tp_9m2']];
            }
            $this->table(['Tingkat | Mapel', 'Siswa', 'STS Terisi', 'SAS Terisi', 'NA Sem', 'TP 9M1', 'TP 9M2'], $rows);
        }

        if (! empty($s['placeholder_sas_skipped'])) {
            $this->newLine();
            $this->warn('Blok SAS placeholder (75 seragam, ujian SAS kosong) dilewati agar tampil "-":');
            foreach ($s['placeholder_sas_skipped'] as $k => $cnt) {
                $this->line("  - {$k}: {$cnt} siswa");
            }
        }

        if ($s['formula_errors_count'] > 0) {
            $this->newLine();
            $this->warn("Error formula Excel dilewati sebagai null ({$s['formula_errors_count']} sel):");
            foreach ($s['formula_errors_sample'] as $err) {
                $this->line("  - {$err}");
            }
        }

        if (! empty($res['anomalies'])) {
            $this->newLine();
            $this->warn('Catatan Anomali:');
            foreach ($res['anomalies'] as $a) {
                $this->line("  - {$a}");
            }
        }

        $this->newLine();
        if (! $commit) {
            $this->warn('Mode DRY-RUN selesai. Tidak ada nilai yang ditulis ke database. Gunakan --commit untuk menyimpan.');
        } else {
            $this->info('Selesai: impor bertahap telah disimpan ke database.');
        }

        return self::SUCCESS;
    }
}
