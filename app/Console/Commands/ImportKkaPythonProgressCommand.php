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

class ImportKkaPythonProgressCommand extends Command
{
    protected $signature = 'siwaraga:import-kka-python-progress {file : Path absolut file CSV progres Python KKA} {--commit : Simpan ke database (default: dry-run)}';

    protected $description = 'Olah dan impor nilai TP 3, TP 4, serta AH/NH blok 9M2 KKA Kelas X dari CSV progres Python (skala 60-96 tanpa floor 75).';

    public function handle(PenilaianScoreCalculator $calculator): int
    {
        $filePath = (string) $this->argument('file');
        $commit = (bool) $this->option('commit');

        if (! is_file($filePath)) {
            $this->error("File CSV tidak ditemukan: {$filePath}");
            return self::FAILURE;
        }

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
        $tp3 = $tpsB2->firstWhere('kode_tp', 'TP 3') ?? $tpsB2->get(0);
        $tp4 = $tpsB2->firstWhere('kode_tp', 'TP 4') ?? $tpsB2->get(1);

        if (! $tp3 || ! $tp4 || $tpsB1->isEmpty()) {
            $this->error('TP KKA Semester 1 (TP 1-4) belum lengkap di database.');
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
            ->keyBy(fn ($s) => trim((string) $s->nipd));

        $fh = fopen($filePath, 'r');
        if (! $fh) {
            $this->error("Gagal membuka file CSV: {$filePath}");
            return self::FAILURE;
        }

        $headers = fgetcsv($fh);
        if (! $headers) {
            fclose($fh);
            $this->error('Header CSV kosong.');
            return self::FAILURE;
        }

        // Bersihkan UTF-8 BOM pada header pertama
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($h) => trim((string) $h), $headers);

        $requiredCols = [
            'NIS', 'Nama Siswa',
            'Part 1 (Pengenalan)', 'Part 2 (Operator)', 'Part 3 (Percabangan)', 'Part 4 (Perulangan)',
            'Part 5 (Struktur Data)', 'Part 6 (Fungsi)', 'Part 7 (File & Error)',
            'Part 8 (Capstone Status)', 'Total XP',
        ];
        foreach ($requiredCols as $req) {
            if (! in_array($req, $headers, true)) {
                fclose($fh);
                $this->error("Kolom CSV wajib tidak ditemukan: '{$req}'");
                return self::FAILURE;
            }
        }

        $entries = [];
        $skipped = [];
        $seen = [];

        while (($rawRow = fgetcsv($fh)) !== false) {
            if (count($rawRow) < count($headers)) {
                continue;
            }
            $row = array_combine($headers, $rawRow);
            $nis = trim((string) ($row['NIS'] ?? ''));
            $namaCsv = trim((string) ($row['Nama Siswa'] ?? ''));
            if ($nis === '' && $namaCsv === '') {
                continue;
            }

            $siswa = $byNipd->get($nis);
            if (! $siswa) {
                $skipped[] = "{$nis} — {$namaCsv} (nonaktif/pindah/contoh)";
                continue;
            }

            if (isset($seen[$siswa->id])) {
                continue;
            }
            $seen[$siswa->id] = true;

            $parsePart = static function (string $val): int {
                if (preg_match('/(\d+)\s*\/\s*\d+/', trim($val), $m)) {
                    return (int) $m[1];
                }
                return 0;
            };

            $basicDone = $parsePart($row['Part 1 (Pengenalan)'])
                + $parsePart($row['Part 2 (Operator)'])
                + $parsePart($row['Part 3 (Percabangan)'])
                + $parsePart($row['Part 4 (Perulangan)']);

            $advDone = $parsePart($row['Part 5 (Struktur Data)'])
                + $parsePart($row['Part 6 (Fungsi)'])
                + $parsePart($row['Part 7 (File & Error)']);

            $totalDone = $basicDone + $advDone;
            $xp = (int) trim((string) ($row['Total XP'] ?? '0'));
            $xpRatio = min(1.0, max(0.0, $xp / 2530.0));
            $capstone = strtoupper(trim((string) ($row['Part 8 (Capstone Status)'] ?? ''))) === 'PENDING' ? 1 : 0;

            $tp4Score = (float) round(60 + ($totalDone / 35.0) * 24 + $xpRatio * 9 + $capstone * 3);
            $tp3Score = (float) round(62 + ($basicDone / 20.0) * 15 + ($advDone / 15.0) * 7 + $xpRatio * 7 + $capstone * 5);
            $nh9m2 = round(($tp3Score + $tp4Score) / 2, 2);

            $entries[] = [
                'siswa' => $siswa,
                'total_done' => $totalDone,
                'xp' => $xp,
                'capstone' => $capstone,
                'tp3' => $tp3Score,
                'tp4' => $tp4Score,
                'nh9m2' => $nh9m2,
            ];
        }
        fclose($fh);

        $modeLabel = $commit ? 'COMMIT (SIMPAN KE DB)' : 'DRY-RUN (AUDIT SAJA)';
        $this->info("=== Olah & Impor TP 3, TP 4, NH 9M2 KKA dari CSV Python [{$modeLabel}] ===");

        $settings = PengaturanPenilaian::getActive();
        $kkm = (float) ($kka->kkm_default ?? 75);
        $computedCount = 0;
        $stillNull = [];
        $dist = ['<75' => 0, '75-80' => 0, '81-87' => 0, '88-93' => 0, '94-100' => 0];

        $run = function () use ($entries, $kka, $sem, $tp3, $tp4, $tpsB1, $tpsB2, $allTps, $kkm, $settings, $calculator, $commit, &$computedCount, &$stillNull, &$dist): void {
            foreach ($entries as $e) {
                $siswa = $e['siswa'];

                if ($commit) {
                    NilaiMapelPilihanFormatif::updateOrCreate(
                        [
                            'mapel_pilihan_id' => $kka->id,
                            'siswa_id' => $siswa->id,
                            'semester_id' => $sem->id,
                            'mapel_pilihan_tp_id' => $tp3->id,
                        ],
                        [
                            'kode_ah' => $tp3->kode_ah ?: 'AH 3',
                            'nilai' => $e['tp3'],
                        ]
                    );

                    NilaiMapelPilihanFormatif::updateOrCreate(
                        [
                            'mapel_pilihan_id' => $kka->id,
                            'siswa_id' => $siswa->id,
                            'semester_id' => $sem->id,
                            'mapel_pilihan_tp_id' => $tp4->id,
                        ],
                        [
                            'kode_ah' => $tp4->kode_ah ?: 'AH 4',
                            'nilai' => $e['tp4'],
                        ]
                    );

                    NilaiMapelPilihanHarian::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'mapel_pilihan_id' => $kka->id,
                            'target_periode' => '9M2',
                        ],
                        [
                            'nilai' => $e['nh9m2'],
                        ]
                    );
                }

                // Muat 9M1 eksisting + sumatif eksisting + 9M2 baru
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
                $tpScores[$tp3->id] = $e['tp3'];
                $tpScores[$tp4->id] = $e['tp4'];

                $nh1Rec = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $kka->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('target_periode', '9M1')
                    ->first();
                $nh1Val = ($nh1Rec && $nh1Rec->nilai !== null && is_numeric($nh1Rec->nilai)) ? (float) $nh1Rec->nilai : null;

                $sumRec = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $kka->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $sem->id)
                    ->first();
                $stsVal = ($sumRec && $sumRec->sts_1 !== null && is_numeric($sumRec->sts_1)) ? (float) $sumRec->sts_1 : null;
                $sasVal = ($sumRec && $sumRec->sas !== null && is_numeric($sumRec->sas)) ? (float) $sumRec->sas : null;

                $resB1 = $calculator->calculate9MBlock($tpScores, $nh1Val, $stsVal, $kkm, $tpsB1, null, $settings, true);
                $resB2 = $calculator->calculate9MBlock($tpScores, $e['nh9m2'], $sasVal, $kkm, $tpsB2, null, $settings, true);
                $resSem = $calculator->calculatePemerintahSemester($resB1, $resB2, $tpScores, $allTps, $kkm, $settings);

                if ($resSem['nilai_akhir'] !== null) {
                    $computedCount++;
                    $na = (float) $resSem['nilai_akhir'];
                    if ($na < 75) {
                        $dist['<75']++;
                    } elseif ($na <= 80) {
                        $dist['75-80']++;
                    } elseif ($na <= 87) {
                        $dist['81-87']++;
                    } elseif ($na <= 93) {
                        $dist['88-93']++;
                    } else {
                        $dist['94-100']++;
                    }
                } else {
                    $stillNull[] = "{$siswa->nama} ({$siswa->nipd}, {$siswa->rombel?->nama}) — 9M1={$resB1['status']}, 9M2={$resB2['status']} (SAS=" . ($sasVal ?? 'NULL') . ')';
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

        $tp3Vals = array_column($entries, 'tp3');
        $tp4Vals = array_column($entries, 'tp4');
        $nhVals = array_column($entries, 'nh9m2');

        $this->newLine();
        $this->info('Siswa cocok: ' . count($entries) . ' / ' . $activeStudents->count());
        $this->line('Baris dilewati (nonaktif/pindah/contoh): ' . count($skipped));
        foreach ($skipped as $sk) {
            $this->line("  - {$sk}");
        }

        if (! empty($entries)) {
            $this->newLine();
            $this->info('Statistik Komponen 9M2:');
            $this->line(sprintf('  TP 3 (Konten AI): min=%d, max=%d, avg=%.2f, <75=%d', min($tp3Vals), max($tp3Vals), array_sum($tp3Vals) / count($tp3Vals), count(array_filter($tp3Vals, fn ($v) => $v < 75))));
            $this->line(sprintf('  TP 4 (Python)   : min=%d, max=%d, avg=%.2f, <75=%d', min($tp4Vals), max($tp4Vals), array_sum($tp4Vals) / count($tp4Vals), count(array_filter($tp4Vals, fn ($v) => $v < 75))));
            $this->line(sprintf('  NH/AH 9M2       : min=%.2f, max=%.2f, avg=%.2f, <75=%d', min($nhVals), max($nhVals), array_sum($nhVals) / count($nhVals), count(array_filter($nhVals, fn ($v) => $v < 75))));
            $diffCount = count(array_filter($entries, fn ($e) => $e['tp3'] !== $e['tp4']));
            $this->line("  TP 3 != TP 4    : {$diffCount} / " . count($entries) . ' siswa');
        }

        $this->newLine();
        $this->info("Nilai Akhir Semester 1 KKA terhitung: {$computedCount} / {$activeStudents->count()} siswa");
        $this->line('Distribusi NA Rapor: ' . json_encode($dist));

        if (! empty($stillNull)) {
            $this->warn('Masih "-" di Rapor Pemerintah:');
            foreach ($stillNull as $sn) {
                $this->line("  - {$sn}");
            }
        }

        $this->newLine();
        if (! $commit) {
            $this->warn('Mode DRY-RUN selesai. Tidak ada data yang ditulis ke DB. Tambahkan --commit untuk menyimpan.');
        } else {
            $this->info('Selesai: nilai TP 3, TP 4, & NH 9M2 KKA berhasil disimpan dan Nilai Akhir dihitung ulang.');
        }

        return self::SUCCESS;
    }
}
