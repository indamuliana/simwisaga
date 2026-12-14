<?php

namespace App\Console\Commands;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Services\SeniBudayaTpBankService;
use Illuminate\Console\Command;

class SyncSeniBudayaTpCommand extends Command
{
    protected $signature = 'siwaraga:sync-senbud-tp
        {--tahun-ajaran-id= : ID Tahun Ajaran target (default: Tahun Ajaran aktif)}
        {--semester-id= : ID Semester spesifik (opsional, jika diisi hanya menyinkronkan semester ini)}
        {--cabang= : Kode atau ID cabang Seni Budaya spesifik (opsional)}
        {--clean-dummy : Hapus TP dummy generik (target=sts) sebelum sinkronisasi}
        {--dry-run : Pratinjau perubahan tanpa menulis ke database}';

    protected $description = 'Mengisi dan menyinkronkan Tujuan Pembelajaran (TP) standar Kurikulum Merdeka untuk setiap cabang Seni Budaya.';

    public function handle(SeniBudayaTpBankService $bankService): int
    {
        $cabangOpt = $this->option('cabang');
        $cabangId = null;

        if ($cabangOpt !== null && $cabangOpt !== '') {
            $cabang = is_numeric($cabangOpt)
                ? SeniBudaya::find((int) $cabangOpt)
                : SeniBudaya::whereRaw('LOWER(kode) = ?', [strtolower(trim($cabangOpt))])
                    ->orWhereRaw('LOWER(nama) = ?', [strtolower(trim($cabangOpt))])
                    ->first();

            if (!$cabang) {
                $this->error("Cabang Seni Budaya tidak ditemukan: {$cabangOpt}");
                return self::FAILURE;
            }
            $cabangId = $cabang->id;
        }

        $cleanDummy = (bool) $this->option('clean-dummy');
        $dryRun = (bool) $this->option('dry-run');

        $semesterId = $this->option('semester-id');
        if ($semesterId) {
            $semester = Semester::with('tahunAjaran')->find((int) $semesterId);
            if (!$semester) {
                $this->error("Semester dengan ID {$semesterId} tidak ditemukan.");
                return self::FAILURE;
            }

            $this->info("Target Semester: {$semester->id} (" . ucfirst($semester->semester) . " {$semester->tahunAjaran?->nama})");
            $result = $bankService->syncForSemester($semester, $cabangId, $cleanDummy, $dryRun);
        } else {
            $taId = $this->option('tahun-ajaran-id');
            $ta = $taId
                ? TahunAjaran::find((int) $taId)
                : (TahunAjaran::where('is_active', true)->first() ?? TahunAjaran::latest('id')->first());

            if (!$ta) {
                $this->error('Tahun Ajaran target tidak ditemukan.');
                return self::FAILURE;
            }

            $this->info("Target Tahun Ajaran: {$ta->id} ({$ta->nama})");
            $result = $bankService->syncForTahunAjaran($ta->id, $cabangId, $cleanDummy, $dryRun);
        }

        $this->table(
            ['Cabang', 'Semester', 'Kode', 'Target Asesmen', 'Status'],
            array_map(fn($it) => [$it['cabang'], $it['semester'], $it['kode'], $it['target_asesmen'], $it['status']], $result['items'])
        );

        $this->table(
            ['Ringkasan', 'Jumlah'],
            [
                ['TP Baru Dibuat', $result['created']],
                ['TP Diperbarui', $result['updated']],
                ['TP Sudah Sama (Unchanged)', $result['unchanged']],
                ['TP Dummy Dibersihkan', $result['cleaned_dummy']],
            ]
        );

        if (!empty($result['skipped_cabangs'])) {
            $this->warn('Cabang dilewati (belum ada di bank TP standar): ' . implode(', ', $result['skipped_cabangs']));
        }

        if ($dryRun) {
            $this->info('Mode --dry-run selesai. Tidak ada perubahan yang disimpan ke database.');
        } else {
            $this->info('Sinkronisasi TP Seni Budaya selesai.');
        }

        return self::SUCCESS;
    }
}
