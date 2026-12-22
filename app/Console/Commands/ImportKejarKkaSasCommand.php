<?php

namespace App\Console\Commands;

use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Services\PenilaianScoreCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportKejarKkaSasCommand extends Command
{
    protected $signature = 'siwaraga:import-kejar-kka-sas {files* : Satu atau lebih path file Excel ekspor Kejar.id} {--commit : Simpan ke database (default: dry-run)}';

    protected $description = 'Impor nilai SAS (9M2) KKA Kelas X dari file ekspor Kejar.id (kolom NA, min 75; Formatif & AH 9M2 = 75).';

    public function handle(PenilaianScoreCalculator $calculator): int
    {
        $files = (array) $this->argument('files');
        $commit = (bool) $this->option('commit');

        $ta = TahunAjaran::where('nama', '2026/2027')->first()
            ?? TahunAjaran::where('is_active', true)->first();
        $sem = $ta
            ? Semester::where('tahun_ajaran_id', $ta->id)->where('semester', 'ganjil')->first()
            : Semester::where('is_active', true)->first();

        if (! $sem) {
            $this->error('Semester Ganjil TA 2026/2027 tidak ditemukan.');
            return self::FAILURE;
        }

        $kka = MapelPilihan::where('tahun_ajaran_id', $ta->id)->where('kode', 'KKA')->first();
        if (! $kka) {
            $this->error('MapelPilihan kode KKA tidak ditemukan.');
            return self::FAILURE;
        }

        $allTps = MapelPilihanTp::where('mapel_pilihan_id', $kka->id)
            ->where('semester_id', $sem->id)
            ->orderBy('urutan')
            ->get();
        $tpsB1 = $allTps->where('target_periode', '9M1')->values();
        $tpsB2 = $allTps->where('target_periode', '9M2')->values();

        if ($tpsB1->isEmpty() || $tpsB2->isEmpty()) {
            $this->error('TP KKA Semester 1 (9M1 / 9M2) belum lengkap di database.');
            return self::FAILURE;
        }

        $enrolledIds = MapelPilihanAnggota::where('mapel_pilihan_id', $kka->id)
            ->where('status', 'aktif')
            ->pluck('siswa_id')
            ->all();

        $activeStudents = Siswa::with('rombel')
            ->whereIn('id', $enrolledIds)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
            ->whereHas('rombel', fn ($q) => $q->where('tingkat', 'X'))
            ->get();

        $byNipd = $activeStudents
            ->filter(fn ($s) => trim((string) $s->nipd) !== '')
            ->keyBy(fn ($s) => $this->normalizeNipd($s->nipd));

        $byNama = $activeStudents->groupBy(fn ($s) => $this->normalizeName($s->nama));

        $modeLabel = $commit ? 'COMMIT (SIMPAN KE DB)' : 'DRY-RUN (AUDIT SAJA)';
        $this->info("=== Impor SAS KKA dari Kejar.id [{$modeLabel}] ===");
        $this->line('File: ' . count($files) . " file | KKA #{$kka->id} | Sem #{$sem->id} ({$sem->semester}, TA {$ta?->nama})");

        $entries = [];
        $notFound = [];
        $nameFallbackMatches = [];
        $seenSiswaIds = [];
        $skippedNotTaken = [];
        $flooredCount = 0;
        $exact75Count = 0;
        $above75Count = 0;
        $invalidLayouts = [];

        foreach ($files as $filePath) {
            if (! is_file($filePath)) {
                $this->error("File tidak ditemukan: {$filePath}");
                return self::FAILURE;
            }

            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestDataRow();
            $kelasLabel = trim((string) $sheet->getCell('A4')->getValue());

            // Deteksi baris header (cari "Nama Lengkap", "NIS", "NA")
            $headerRow = null;
            for ($r = 1; $r <= min(25, $highestRow); $r++) {
                $a = strtolower(trim((string) $sheet->getCell("A{$r}")->getValue()));
                $b = strtolower(trim((string) $sheet->getCell("B{$r}")->getValue()));
                $l = strtolower(trim((string) $sheet->getCell("L{$r}")->getValue()));
                if (str_contains($a, 'nama') && $b === 'nis' && $l === 'na') {
                    $headerRow = $r;
                    break;
                }
            }

            if ($headerRow === null) {
                $invalidLayouts[] = basename($filePath) . " ({$kelasLabel})";
                continue;
            }

            // Mulai setelah baris subheader (jika baris berikut A kosong)
            $startRow = $headerRow + 1;
            if (trim((string) $sheet->getCell("A{$startRow}")->getValue()) === '') {
                $startRow++;
            }

            for ($r = $startRow; $r <= $highestRow; $r++) {
                $namaFile = trim((string) $sheet->getCell("A{$r}")->getValue());
                $nisRaw = $sheet->getCell("B{$r}")->getValue();
                $nis = $this->normalizeNipd($nisRaw !== null ? (string) $nisRaw : '');
                if ($namaFile === '' && $nis === '') {
                    continue;
                }

                $siswa = $nis !== '' ? $byNipd->get($nis) : null;
                if (! $siswa) {
                    $normName = $this->normalizeName($namaFile);
                    $matches = $byNama->get($normName, collect());
                    if ($matches->count() === 1) {
                        $siswa = $matches->first();
                        $nameFallbackMatches[] = "{$namaFile} (Kejar NIS: {$nis}) -> {$siswa->nama} (DB NIPD: {$siswa->nipd}, {$siswa->rombel?->nama})";
                    } elseif ($matches->count() > 1) {
                        $this->error("Pencocokan nama ambigu untuk '{$namaFile}' (NIS: {$nis}) di " . basename($filePath));
                        return self::FAILURE;
                    } else {
                        $notFound[] = basename($filePath) . " R{$r}: {$namaFile} (NIS: {$nis})";
                        continue;
                    }
                }

                if (isset($seenSiswaIds[$siswa->id])) {
                    $this->warn("Duplikat siswa dilewati: {$siswa->nama} ({$siswa->nipd}) di " . basename($filePath) . " R{$r}");
                    continue;
                }
                $seenSiswaIds[$siswa->id] = true;

                $naRaw = $sheet->getCell("L{$r}")->getValue();
                $naStr = trim((string) ($naRaw ?? ''));
                $catPengawas = trim(strip_tags((string) ($sheet->getCell("N{$r}")->getValue() ?? '')));

                if ($naStr === '' || $naStr === '-' || ! is_numeric(str_replace(',', '.', $naStr))) {
                    $skippedNotTaken[] = "{$siswa->nama} ({$siswa->nipd}, {$siswa->rombel?->nama}) — NA=\"{$naStr}\" | Catatan: " . ($catPengawas !== '' ? $catPengawas : '-');
                    continue;
                }

                $rawNa = round((float) str_replace(',', '.', $naStr), 2);
                $effectiveSas = $rawNa < 75.0 ? 75.0 : $rawNa;
                if ($rawNa < 75.0) {
                    $flooredCount++;
                } elseif (abs($rawNa - 75.0) < 0.001) {
                    $exact75Count++;
                } else {
                    $above75Count++;
                }

                $entries[] = [
                    'siswa' => $siswa,
                    'raw_na' => $rawNa,
                    'effective_sas' => $effectiveSas,
                    'file' => basename($filePath),
                ];
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        if (! empty($invalidLayouts)) {
            $this->error('Format kolom tidak sesuai (diharapkan A=Nama, B=NIS, L=NA): ' . implode(', ', $invalidLayouts));
            return self::FAILURE;
        }

        $settings = PengaturanPenilaian::getActive();
        $kkm = (float) ($kka->kkm_default ?? 75);
        $computedCount = 0;
        $stillNull = [];

        $run = function () use ($entries, $kka, $sem, $tpsB1, $tpsB2, $allTps, $kkm, $settings, $calculator, $commit, &$computedCount, &$stillNull): void {
            foreach ($entries as $entry) {
                $siswa = $entry['siswa'];
                $sasVal = (float) $entry['effective_sas'];

                if ($commit) {
                    foreach ($tpsB2 as $tpModel) {
                        NilaiMapelPilihanFormatif::updateOrCreate(
                            [
                                'mapel_pilihan_id' => $kka->id,
                                'siswa_id' => $siswa->id,
                                'semester_id' => $sem->id,
                                'mapel_pilihan_tp_id' => $tpModel->id,
                            ],
                            [
                                'kode_ah' => $tpModel->kode_ah ?: 'AH 3',
                                'nilai' => 75.0,
                            ]
                        );
                    }

                    NilaiMapelPilihanHarian::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'mapel_pilihan_id' => $kka->id,
                            'target_periode' => '9M2',
                        ],
                        [
                            'nilai' => 75.0,
                        ]
                    );

                    $sumRec = NilaiMapelPilihanSumatif::firstOrNew([
                        'mapel_pilihan_id' => $kka->id,
                        'siswa_id' => $siswa->id,
                        'semester_id' => $sem->id,
                    ]);
                    $sumRec->sas = $sasVal;
                    $sumRec->save();
                }

                // Muat nilai 9M1 eksisting + 9M2 baru untuk kalkulasi preview/simpan
                $existingFmts = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $kka->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $sem->id)
                    ->get();

                $tpScores = [];
                foreach ($existingFmts as $f) {
                    if ($f->mapel_pilihan_tp_id && $f->nilai !== null && is_numeric($f->nilai)) {
                        $tpScores[$f->mapel_pilihan_tp_id] = (float) $f->nilai;
                    }
                }
                foreach ($tpsB2 as $tpModel) {
                    $tpScores[$tpModel->id] = 75.0;
                }

                $nh1Rec = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $kka->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('target_periode', '9M1')
                    ->first();
                $nh1Val = ($nh1Rec && $nh1Rec->nilai !== null && is_numeric($nh1Rec->nilai)) ? (float) $nh1Rec->nilai : null;
                $nh2Val = 75.0;

                $sumExisting = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $kka->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $sem->id)
                    ->first();
                $stsVal = ($sumExisting && $sumExisting->sts_1 !== null && is_numeric($sumExisting->sts_1)) ? (float) $sumExisting->sts_1 : null;

                $resB1 = $calculator->calculate9MBlock($tpScores, $nh1Val, $stsVal, $kkm, $tpsB1, null, $settings, true);
                $resB2 = $calculator->calculate9MBlock($tpScores, $nh2Val, $sasVal, $kkm, $tpsB2, null, $settings, true);
                $resSem = $calculator->calculatePemerintahSemester($resB1, $resB2, $tpScores, $allTps, $kkm, $settings);

                if ($resSem['nilai_akhir'] !== null) {
                    $computedCount++;
                } else {
                    $stillNull[] = "{$siswa->nama} ({$siswa->nipd}, {$siswa->rombel?->nama}) — 9M1={$resB1['status']} ({$resB1['deskripsi_tertinggi']}), 9M2={$resB2['status']} (SAS={$sasVal})";
                }

                if ($commit) {
                    NilaiMapelPilihanAkhir::updateOrCreate(
                        [
                            'mapel_pilihan_id' => $kka->id,
                            'siswa_id' => $siswa->id,
                            'semester_id' => $sem->id,
                        ],
                        [
                            'nilai_akhir' => $resSem['nilai_akhir'],
                            'predikat' => $resSem['predikat'],
                            'status' => $resSem['status'],
                            'deskripsi_tertinggi' => $resSem['deskripsi_tertinggi'],
                            'deskripsi_terendah' => $resSem['deskripsi_terendah'],
                            'data_9m' => [
                                '9M1' => $resB1,
                                '9M2' => $resB2,
                            ],
                        ]
                    );
                }
            }
        };

        if ($commit) {
            DB::transaction($run);
        } else {
            $run();
        }

        $this->newLine();
        $this->info('Siswa cocok di file: ' . count($seenSiswaIds) . ' / ' . $activeStudents->count());
        $this->line('Tidak ditemukan di DB: ' . count($notFound));
        foreach ($notFound as $nf) {
            $this->warn("  - {$nf}");
        }

        if (! empty($nameFallbackMatches)) {
            $this->line('Cocok via fallback nama (perbedaan NIS Kejar.id vs NIPD DB):');
            foreach ($nameFallbackMatches as $m) {
                $this->line("  - {$m}");
            }
        }

        $this->newLine();
        $this->info('SAS diimpor: ' . count($entries) . " siswa (dinaikkan <75 -> 75: {$flooredCount} | tepat 75: {$exact75Count} | >75: {$above75Count})");
        $this->line('Dilewati (belum mengerjakan / NA kosong): ' . count($skippedNotTaken));
        foreach ($skippedNotTaken as $sk) {
            $this->line("  - {$sk}");
        }

        $this->newLine();
        $this->info("Nilai Akhir Semester 1 KKA terhitung: {$computedCount} / {$activeStudents->count()} siswa");
        if (! empty($stillNull)) {
            $this->warn('Masih "-" di Rapor Pemerintah karena komponen 9M1 belum lengkap:');
            foreach ($stillNull as $sn) {
                $this->line("  - {$sn}");
            }
        }

        $this->newLine();
        if (! $commit) {
            $this->warn('Mode DRY-RUN selesai. Tidak ada data yang ditulis ke DB. Tambahkan --commit untuk menyimpan.');
        } else {
            $this->info('Selesai: nilai SAS KKA dari Kejar.id berhasil disimpan & Nilai Akhir dihitung ulang.');
        }

        return self::SUCCESS;
    }

    protected function normalizeNipd(?string $raw): string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return '';
        }
        if (is_numeric($s) && (str_contains($s, '.') || stripos($s, 'e') !== false)) {
            return sprintf('%.0f', (float) $s);
        }
        return preg_replace('/\.0+$/', '', $s);
    }

    protected function normalizeName(?string $raw): string
    {
        return strtolower(trim(preg_replace('/\s+/u', ' ', (string) $raw)));
    }
}
