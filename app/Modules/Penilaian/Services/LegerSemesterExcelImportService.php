<?php

namespace App\Modules\Penilaian\Services;

use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Ekstrakurikuler\Services\EkstrakurikulerService;
use App\Modules\Ekstrakurikuler\Services\UpdSenbudMasterImportService;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiAkhir;
use App\Modules\Penilaian\Models\NilaiAsesmenHarian;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Models\TujuanPembelajaran;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ZipArchive;
use XMLReader;

class LegerSemesterExcelImportService
{
    public const PLACEHOLDER_TP_DESC = '[Menunggu deskripsi guru]';

    protected PenilaianScoreCalculator $calculator;
    protected array $sharedStrings = [];
    protected array $sheetPaths = [];
    protected array $anomalies = [];
    protected array $stats = [];

    public function __construct(?PenilaianScoreCalculator $calculator = null)
    {
        $this->calculator = $calculator ?: new PenilaianScoreCalculator();
    }

    /**
     * Jalankan parsing + audit (dry-run) dan opsional commit ke database.
     */
    public function import(string $filePath, Semester $semester, bool $commit = false): array
    {
        if (! is_file($filePath)) {
            throw new \InvalidArgumentException("File Excel tidak ditemukan: {$filePath}");
        }

        $this->anomalies = [];
        $this->stats = [
            'commit' => $commit,
            'students_matched' => ['X' => 0, 'XI' => 0],
            'students_skipped_inactive' => [],
            'students_not_found' => [],
            'tps_upserted' => 0,
            'tps_synthetic_created' => 0,
            'formatif_saved' => 0,
            'ah_saved' => 0,
            'nh_saved' => 0,
            'sumatif_saved' => 0,
            'nilai_akhir_saved' => 0,
            'mapil_formatif_saved' => 0,
            'mapil_sumatif_saved' => 0,
            'mapil_akhir_saved' => 0,
            'senbud_updated' => 0,
            'ekskul_sas_updated' => 0,
            'placeholder_sas_skipped' => [],
            'formula_errors_count' => 0,
            'formula_errors_sample' => [],
            'subject_summary' => [],
        ];

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException("Gagal membuka arsip XLSX: {$filePath}");
        }

        try {
            $this->loadWorkbookMetadata($zip);
            $this->loadSharedStrings($zip);

            $tps9m1 = [
                'X' => $this->parseRaporSheetTps($zip, 'Rapor X', 'X'),
                'XI' => $this->parseRaporSheetTps($zip, 'Rapor XI', 'XI'),
            ];
            $tps9m2 = [
                'X' => $this->parseDeskripsiSheetTps($zip, 'DESKRIPSI X', 'X'),
                'XI' => $this->parseDeskripsiSheetTps($zip, 'DESKRIPSI XI', 'XI'),
            ];

            $sheetsToProcess = [
                'X' => 'Kelas X',
                'XI' => 'Kelas XI',
            ];

            $parsedSheets = [];
            foreach ($sheetsToProcess as $tingkat => $sheetName) {
                if (! isset($this->sheetPaths[$sheetName])) {
                    $this->anomalies[] = "Sheet '{$sheetName}' tidak ditemukan di file Excel.";
                    continue;
                }
                $parsedSheets[$tingkat] = $this->parseKelasSheet($zip, $sheetName, $tingkat);
            }
        } finally {
            $zip->close();
        }

        // Jalankan pencocokan siswa & kalkulasi / penyimpanan
        $process = function () use ($parsedSheets, $tps9m1, $tps9m2, $semester, $commit): void {
            $settings = PengaturanPenilaian::getActive();

            $allStudents = Siswa::with('rombel.jurusan')->get();
            $studentsByNipd = $allStudents
                ->filter(fn ($s) => trim((string) $s->nipd) !== '')
                ->keyBy(fn ($s) => $this->normalizeNipd($s->nipd));

            $mapelsByKode = Mapel::all()->keyBy(fn ($m) => strtoupper(trim((string) $m->kode)));
            $mapilsByKode = MapelPilihan::where('tahun_ajaran_id', $semester->tahun_ajaran_id)
                ->get()
                ->keyBy(fn ($m) => strtoupper(trim((string) $m->kode)));

            // Preload primary PenugasanMengajar per (rombel_id, mapel_id) — JP DESC, id ASC
            $allPms = PenugasanMengajar::where('semester_id', $semester->id)
                ->orderByDesc('jp')
                ->orderBy('id')
                ->get();
            $primaryPmMap = [];
            foreach ($allPms as $pm) {
                $key = "{$pm->rombel_id}_{$pm->mapel_id}";
                if (! isset($primaryPmMap[$key])) {
                    $primaryPmMap[$key] = $pm;
                }
            }

            // Kumpulkan skor per (pm_id, siswa_id) agar bisa menentukan jumlah kolom formatif maksimum & transaksi rapi
            $pmBuckets = [];       // [pm_id => ['pm' => ..., 'mapel_kode' => ..., 'tingkat' => ..., 'jurusan_kode' => ..., 'students' => [siswa_id => [...]]]]
            $mapilBuckets = [];    // [mapil_id => ['mapil' => ..., 'tingkat' => ..., 'students' => [siswa_id => [...]]]]
            $senbudRows = [];      // [siswa_id => [...]]
            $ekskulSasRows = [];   // [[siswa_id, upd_nama, sas_raw], ...]

            $senbudBySiswa = SeniBudayaAnggota::with('seniBudaya')
                ->where('semester_id', $semester->id)
                ->where('status_keanggotaan', 'aktif')
                ->get()
                ->keyBy('siswa_id');

            $mapilAnggotaBySiswa = MapelPilihanAnggota::with('mapelPilihan')
                ->where('status', 'aktif')
                ->where(fn ($q) => $q->where('tahun_ajaran_id', $semester->tahun_ajaran_id)->orWhereNull('tahun_ajaran_id'))
                ->get()
                ->groupBy('siswa_id');

            foreach ($parsedSheets as $tingkat => $sheetData) {
                $blocks = $sheetData['blocks'];
                foreach ($sheetData['students'] as $rowNum => $sRow) {
                    $nis = $this->normalizeNipd($sRow['nis']);
                    if ($nis === '') {
                        continue;
                    }

                    $siswa = $studentsByNipd->get($nis);
                    if (! $siswa) {
                        $this->stats['students_not_found'][] = [
                            'sheet' => "Kelas {$tingkat}",
                            'row' => $rowNum,
                            'nis' => $nis,
                            'nama' => $sRow['nama'],
                        ];
                        continue;
                    }

                    if (! $siswa->is_active || ($siswa->status && $siswa->status !== 'aktif')) {
                        $this->stats['students_skipped_inactive'][] = [
                            'sheet' => "Kelas {$tingkat}",
                            'nis' => $nis,
                            'nama' => $siswa->nama,
                            'status' => $siswa->status ?: 'inactive',
                        ];
                        continue;
                    }

                    $this->stats['students_matched'][$tingkat]++;
                    $jurusanKode = strtoupper(trim((string) ($siswa->rombel?->jurusan?->kode ?? '')));

                    foreach ($blocks as $block) {
                        $resolved = $this->resolveBlockTarget($block['header'], $tingkat, $jurusanKode);
                        if ($resolved === null) {
                            continue;
                        }

                        $rawVals = $sRow['blocks'][$block['id']] ?? null;
                        if (! $rawVals) {
                            continue;
                        }

                        $stsData = $this->extractPeriodScores($rawVals['sts'], "Kelas {$tingkat}", $rowNum, $nis, $block['header'], false);
                        $sasData = $this->extractPeriodScores($rawVals['sas'], "Kelas {$tingkat}", $rowNum, $nis, $block['header'], true);

                        if ($sasData['is_placeholder']) {
                            $keyPh = "{$tingkat}:{$block['header']}";
                            $this->stats['placeholder_sas_skipped'][$keyPh] = ($this->stats['placeholder_sas_skipped'][$keyPh] ?? 0) + 1;
                        }

                        if ($resolved['type'] === 'mapel') {
                            $mapel = $mapelsByKode->get($resolved['kode']);
                            if (! $mapel) {
                                $this->anomalies[] = "Mapel kode {$resolved['kode']} tidak ditemukan di DB (sheet Kelas {$tingkat}).";
                                continue;
                            }
                            $pmKey = "{$siswa->rombel_id}_{$mapel->id}";
                            $pm = $primaryPmMap[$pmKey] ?? null;
                            if (! $pm) {
                                $this->anomalies[] = "PenugasanMengajar tidak ditemukan untuk rombel {$siswa->rombel?->nama} | {$resolved['kode']}.";
                                continue;
                            }
                            if (! isset($pmBuckets[$pm->id])) {
                                $pmBuckets[$pm->id] = [
                                    'pm' => $pm,
                                    'mapel' => $mapel,
                                    'mapel_kode' => $resolved['kode'],
                                    'tingkat' => $tingkat,
                                    'jurusan_kode' => $jurusanKode,
                                    'header' => $block['header'],
                                    'students' => [],
                                ];
                            }
                            $pmBuckets[$pm->id]['students'][$siswa->id] = [
                                'siswa' => $siswa,
                                'sts' => $stsData,
                                'sas' => $sasData,
                            ];
                        } elseif ($resolved['type'] === 'senbud') {
                            $senbudRows[$siswa->id] = [
                                'siswa' => $siswa,
                                'sts' => $stsData,
                                'sas' => $sasData,
                            ];
                        } elseif ($resolved['type'] === 'mapil_kka') {
                            $kka = $mapilsByKode->get('KKA');
                            if ($kka) {
                                $mapilBuckets[$kka->id]['mapil'] = $kka;
                                $mapilBuckets[$kka->id]['tingkat'] = 'X';
                                $mapilBuckets[$kka->id]['students'][$siswa->id] = [
                                    'siswa' => $siswa,
                                    'sts' => $stsData,
                                    'sas' => $sasData,
                                ];
                            }
                        } elseif ($resolved['type'] === 'mapil_xi') {
                            $anggotas = $mapilAnggotaBySiswa->get($siswa->id, collect());
                            foreach ($anggotas as $ang) {
                                $mp = $ang->mapelPilihan;
                                if (! $mp || ! $mp->is_active) {
                                    continue;
                                }
                                $mapilBuckets[$mp->id]['mapil'] = $mp;
                                $mapilBuckets[$mp->id]['tingkat'] = 'XI';
                                $mapilBuckets[$mp->id]['students'][$siswa->id] = [
                                    'siswa' => $siswa,
                                    'sts' => $stsData,
                                    'sas' => $sasData,
                                ];
                            }
                        }
                    }

                    // Ekstrakurikuler SAS (hanya jika terisi)
                    foreach ($sRow['upd_sas'] as $updSlot) {
                        if ($updSlot['nama'] !== '' && $updSlot['sas'] !== '') {
                            $ekskulSasRows[] = [
                                'siswa_id' => $siswa->id,
                                'upd_nama' => $updSlot['nama'],
                                'sas_raw' => $updSlot['sas'],
                            ];
                        }
                    }
                }
            }

            // 1. Proses PenugasanMengajar (Mapel Reguler)
            foreach ($pmBuckets as $pmId => $bucket) {
                $pm = $bucket['pm'];
                $mapel = $bucket['mapel'];
                $kode = $bucket['mapel_kode'];
                $tingkat = $bucket['tingkat'];
                $jurusanKode = $bucket['jurusan_kode'];
                $kkm = (float) ($mapel->kkm_default ?? 75);

                $desc9m1 = $this->lookupTps($tps9m1[$tingkat], $kode, $jurusanKode);
                $desc9m2 = $this->lookupTps($tps9m2[$tingkat], $kode, $jurusanKode);

                $maxFmt1 = 0;
                $maxFmt2 = 0;
                $stsValidCount = 0;
                $sasValidCount = 0;
                foreach ($bucket['students'] as $sd) {
                    $maxFmt1 = max($maxFmt1, $this->highestFilledIndex($sd['sts']['formatifs']));
                    $maxFmt2 = max($maxFmt2, $this->highestFilledIndex($sd['sas']['formatifs']));
                    if ($sd['sts']['exam'] !== null) {
                        $stsValidCount++;
                    }
                    if (! $sd['sas']['is_placeholder'] && $sd['sas']['exam'] !== null) {
                        $sasValidCount++;
                    }
                }

                $countTp1 = max(count($desc9m1), $maxFmt1);
                $countTp2 = max(count($desc9m2), $maxFmt2);

                $tpModels1 = collect();
                $tpModels2 = collect();
                $allTpModels = collect();

                for ($i = 0; $i < $countTp1; $i++) {
                    $text = $desc9m1[$i] ?? null;
                    $isSynth = ($text === null || $text === '');
                    $tpText = $isSynth ? self::PLACEHOLDER_TP_DESC : $text;
                    $alokasiAh = $i === 0 ? 'AH 1' : 'AH 2';
                    $tpNo = $i + 1;
                    $this->stats['tps_upserted']++;
                    if ($isSynth) {
                        $this->stats['tps_synthetic_created']++;
                    }

                    if ($commit) {
                        $tpModel = TujuanPembelajaran::updateOrCreate(
                            [
                                'penugasan_mengajar_id' => $pm->id,
                                'target_periode' => '9M1',
                                'urutan' => $tpNo,
                            ],
                            [
                                'kode' => "TP {$tpNo}",
                                'deskripsi' => $tpText,
                                'alokasi_ah' => $alokasiAh,
                                'is_active' => true,
                            ]
                        );
                    } else {
                        $tpModel = new TujuanPembelajaran([
                            'kode' => "TP {$tpNo}",
                            'deskripsi' => $tpText,
                            'target_periode' => '9M1',
                            'alokasi_ah' => $alokasiAh,
                            'urutan' => $tpNo,
                        ]);
                        $tpModel->id = 100000 + $tpNo;
                    }
                    $tpModels1->push($tpModel);
                    $allTpModels->push($tpModel);
                }

                for ($i = 0; $i < $countTp2; $i++) {
                    $text = $desc9m2[$i] ?? null;
                    $isSynth = ($text === null || $text === '');
                    $tpText = $isSynth ? self::PLACEHOLDER_TP_DESC : $text;
                    $alokasiAh = $i === 0 ? 'AH 3' : 'AH 4';
                    $tpNo = $countTp1 + $i + 1;
                    $this->stats['tps_upserted']++;
                    if ($isSynth) {
                        $this->stats['tps_synthetic_created']++;
                    }

                    if ($commit) {
                        $tpModel = TujuanPembelajaran::updateOrCreate(
                            [
                                'penugasan_mengajar_id' => $pm->id,
                                'target_periode' => '9M2',
                                'urutan' => $tpNo,
                            ],
                            [
                                'kode' => "TP {$tpNo}",
                                'deskripsi' => $tpText,
                                'alokasi_ah' => $alokasiAh,
                                'is_active' => true,
                            ]
                        );
                    } else {
                        $tpModel = new TujuanPembelajaran([
                            'kode' => "TP {$tpNo}",
                            'deskripsi' => $tpText,
                            'target_periode' => '9M2',
                            'alokasi_ah' => $alokasiAh,
                            'urutan' => $tpNo,
                        ]);
                        $tpModel->id = 200000 + $tpNo;
                    }
                    $tpModels2->push($tpModel);
                    $allTpModels->push($tpModel);
                }

                $computedSemCount = 0;
                foreach ($bucket['students'] as $siswaId => $sd) {
                    $tpScores = [];

                    // Formatif 9M1
                    foreach ($tpModels1 as $idx => $tpModel) {
                        $val = $sd['sts']['formatifs'][$idx] ?? null;
                        if ($val !== null) {
                            $tpScores[$tpModel->id] = $val;
                            $this->stats['formatif_saved']++;
                            if ($commit) {
                                NilaiFormatif::updateOrCreate(
                                    ['siswa_id' => $siswaId, 'tujuan_pembelajaran_id' => $tpModel->id],
                                    ['nilai' => $val]
                                );
                            }
                        }
                    }

                    // Formatif 9M2 (lewati bila placeholder)
                    if (! $sd['sas']['is_placeholder']) {
                        foreach ($tpModels2 as $idx => $tpModel) {
                            $val = $sd['sas']['formatifs'][$idx] ?? null;
                            if ($val !== null) {
                                $tpScores[$tpModel->id] = $val;
                                $this->stats['formatif_saved']++;
                                if ($commit) {
                                    NilaiFormatif::updateOrCreate(
                                        ['siswa_id' => $siswaId, 'tujuan_pembelajaran_id' => $tpModel->id],
                                        ['nilai' => $val]
                                    );
                                }
                            }
                        }
                    }

                    // Asesmen Harian (AH 1..4) & Nilai Harian (9M1/9M2)
                    $nh1Vals = [];
                    foreach ([0 => 'AH 1', 1 => 'AH 2'] as $idx => $ahCode) {
                        $val = $sd['sts']['ahs'][$idx] ?? null;
                        if ($val !== null) {
                            $nh1Vals[] = $val;
                            $this->stats['ah_saved']++;
                            if ($commit) {
                                NilaiAsesmenHarian::updateOrCreate(
                                    ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id, 'kode_ah' => $ahCode],
                                    ['nilai' => $val]
                                );
                            }
                        }
                    }
                    $nh1 = ! empty($nh1Vals) ? round(array_sum($nh1Vals) / count($nh1Vals), 2) : null;
                    if ($nh1 !== null) {
                        $this->stats['nh_saved']++;
                        if ($commit) {
                            NilaiHarian::updateOrCreate(
                                ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id, 'target_periode' => '9M1'],
                                ['nilai' => $nh1]
                            );
                        }
                    }

                    $nh2 = null;
                    if (! $sd['sas']['is_placeholder']) {
                        $nh2Vals = [];
                        foreach ([0 => 'AH 3', 1 => 'AH 4'] as $idx => $ahCode) {
                            $val = $sd['sas']['ahs'][$idx] ?? null;
                            if ($val !== null) {
                                $nh2Vals[] = $val;
                                $this->stats['ah_saved']++;
                                if ($commit) {
                                    NilaiAsesmenHarian::updateOrCreate(
                                        ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id, 'kode_ah' => $ahCode],
                                        ['nilai' => $val]
                                    );
                                }
                            }
                        }
                        $nh2 = ! empty($nh2Vals) ? round(array_sum($nh2Vals) / count($nh2Vals), 2) : null;
                        if ($nh2 !== null) {
                            $this->stats['nh_saved']++;
                            if ($commit) {
                                NilaiHarian::updateOrCreate(
                                    ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id, 'target_periode' => '9M2'],
                                    ['nilai' => $nh2]
                                );
                            }
                        }
                    }

                    // Sumatif (STS & SAS)
                    $stsVal = $sd['sts']['exam'];
                    $sasVal = $sd['sas']['is_placeholder'] ? null : $sd['sas']['exam'];
                    if ($stsVal !== null || $sasVal !== null) {
                        $this->stats['sumatif_saved']++;
                        if ($commit) {
                            NilaiSumatif::updateOrCreate(
                                ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id],
                                ['sts' => $stsVal, 'sas' => $sasVal]
                            );
                        }
                    }

                    // Hitung & simpan NilaiAkhir
                    $resB1 = $this->calculator->calculate9MBlock($tpScores, $nh1, $stsVal, $kkm, $tpModels1, null, $settings, true);
                    $resB2 = $this->calculator->calculate9MBlock($tpScores, $nh2, $sasVal, $kkm, $tpModels2, null, $settings, true);
                    $resSem = $this->calculator->calculatePemerintahSemester($resB1, $resB2, $tpScores, $allTpModels, $kkm, $settings);

                    if ($resSem['nilai_akhir'] !== null) {
                        $computedSemCount++;
                    }
                    $this->stats['nilai_akhir_saved']++;

                    if ($commit) {
                        NilaiAkhir::updateOrCreate(
                            ['siswa_id' => $siswaId, 'penugasan_mengajar_id' => $pm->id],
                            [
                                'rata_formatif' => $resB2['rata_formatif'] ?? $resB1['rata_formatif'],
                                'rata_tp' => $resB2['rata_tp'] ?? $resB1['rata_tp'],
                                'nh' => $nh2 ?? $nh1,
                                'sumatif' => $sasVal ?? $stsVal,
                                'sts' => $stsVal !== null ? (int) round($stsVal) : null,
                                'sas' => $sasVal !== null ? (int) round($sasVal) : null,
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

                $sumKey = "{$tingkat} | {$kode}";
                if (! isset($this->stats['subject_summary'][$sumKey])) {
                    $this->stats['subject_summary'][$sumKey] = [
                        'students' => 0,
                        'sts_filled' => 0,
                        'sas_filled' => 0,
                        'na_sem_computed' => 0,
                        'tp_9m1' => count($desc9m1),
                        'tp_9m2' => count($desc9m2),
                    ];
                }
                $this->stats['subject_summary'][$sumKey]['students'] += count($bucket['students']);
                $this->stats['subject_summary'][$sumKey]['sts_filled'] += $stsValidCount;
                $this->stats['subject_summary'][$sumKey]['sas_filled'] += $sasValidCount;
                $this->stats['subject_summary'][$sumKey]['na_sem_computed'] += $computedSemCount;
            }

            // 2. Proses Mapel Pilihan (KKA Kelas X & BMW/Ausbildung Kelas XI)
            foreach ($mapilBuckets as $mapilId => $bucket) {
                $mapil = $bucket['mapil'];
                $tingkat = $bucket['tingkat'];
                $kkm = (float) ($mapil->kkm_default ?? 75);
                $kode = strtoupper((string) $mapil->kode);

                // KKA: pertahankan 4 TP baru yang sudah di-seed di DB!
                if ($kode === 'KKA') {
                    $allTps = MapelPilihanTp::where('mapel_pilihan_id', $mapil->id)
                        ->where('semester_id', $semester->id)
                        ->orderBy('urutan')
                        ->get();
                    $tpsB1 = $allTps->where('target_periode', '9M1')->values();
                    $tpsB2 = $allTps->where('target_periode', '9M2')->values();
                } else {
                    $desc9m1 = $this->lookupTps($tps9m1[$tingkat], $kode, '');
                    $desc9m2 = $this->lookupTps($tps9m2[$tingkat], $kode, '');
                    $maxFmt1 = 0;
                    $maxFmt2 = 0;
                    foreach ($bucket['students'] as $sd) {
                        $maxFmt1 = max($maxFmt1, $this->highestFilledIndex($sd['sts']['formatifs']));
                        $maxFmt2 = max($maxFmt2, $this->highestFilledIndex($sd['sas']['formatifs']));
                    }
                    $countTp1 = max(count($desc9m1), $maxFmt1);
                    $countTp2 = max(count($desc9m2), $maxFmt2);
                    $tpsB1 = collect();
                    $tpsB2 = collect();
                    $allTps = collect();
                    for ($i = 0; $i < $countTp1; $i++) {
                        $text = $desc9m1[$i] ?? self::PLACEHOLDER_TP_DESC;
                        $tpNo = $i + 1;
                        if ($commit) {
                            $m = MapelPilihanTp::updateOrCreate(
                                ['mapel_pilihan_id' => $mapil->id, 'semester_id' => $semester->id, 'target_periode' => '9M1', 'urutan' => $tpNo],
                                ['kode_tp' => "TP {$tpNo}", 'kode_ah' => $i === 0 ? 'AH 1' : 'AH 2', 'deskripsi_tp' => $text]
                            );
                        } else {
                            $m = new MapelPilihanTp(['kode_tp' => "TP {$tpNo}", 'kode_ah' => $i === 0 ? 'AH 1' : 'AH 2', 'deskripsi_tp' => $text, 'target_periode' => '9M1', 'urutan' => $tpNo]);
                            $m->id = 300000 + $tpNo;
                        }
                        $tpsB1->push($m);
                        $allTps->push($m);
                    }
                    for ($i = 0; $i < $countTp2; $i++) {
                        $text = $desc9m2[$i] ?? self::PLACEHOLDER_TP_DESC;
                        $tpNo = $countTp1 + $i + 1;
                        if ($commit) {
                            $m = MapelPilihanTp::updateOrCreate(
                                ['mapel_pilihan_id' => $mapil->id, 'semester_id' => $semester->id, 'target_periode' => '9M2', 'urutan' => $tpNo],
                                ['kode_tp' => "TP {$tpNo}", 'kode_ah' => $i === 0 ? 'AH 3' : 'AH 4', 'deskripsi_tp' => $text]
                            );
                        } else {
                            $m = new MapelPilihanTp(['kode_tp' => "TP {$tpNo}", 'kode_ah' => $i === 0 ? 'AH 3' : 'AH 4', 'deskripsi_tp' => $text, 'target_periode' => '9M2', 'urutan' => $tpNo]);
                            $m->id = 400000 + $tpNo;
                        }
                        $tpsB2->push($m);
                        $allTps->push($m);
                    }
                }

                $stsFill = 0;
                $sasFill = 0;
                $naComp = 0;

                foreach ($bucket['students'] as $siswaId => $sd) {
                    $tpScores = [];
                    foreach ($tpsB1 as $idx => $tpModel) {
                        $val = $sd['sts']['formatifs'][$idx] ?? null;
                        if ($val !== null) {
                            $tpScores[$tpModel->id] = $val;
                            $this->stats['mapil_formatif_saved']++;
                            if ($commit) {
                                NilaiMapelPilihanFormatif::updateOrCreate(
                                    ['mapel_pilihan_id' => $mapil->id, 'siswa_id' => $siswaId, 'semester_id' => $semester->id, 'mapel_pilihan_tp_id' => $tpModel->id],
                                    ['kode_ah' => $tpModel->kode_ah ?: ($idx === 0 ? 'AH 1' : 'AH 2'), 'nilai' => $val]
                                );
                            }
                        }
                    }

                    if (! $sd['sas']['is_placeholder']) {
                        foreach ($tpsB2 as $idx => $tpModel) {
                            $val = $sd['sas']['formatifs'][$idx] ?? null;
                            if ($val !== null) {
                                $tpScores[$tpModel->id] = $val;
                                $this->stats['mapil_formatif_saved']++;
                                if ($commit) {
                                    NilaiMapelPilihanFormatif::updateOrCreate(
                                        ['mapel_pilihan_id' => $mapil->id, 'siswa_id' => $siswaId, 'semester_id' => $semester->id, 'mapel_pilihan_tp_id' => $tpModel->id],
                                        ['kode_ah' => $tpModel->kode_ah ?: ($idx === 0 ? 'AH 3' : 'AH 4'), 'nilai' => $val]
                                    );
                                }
                            }
                        }
                    }

                    $nh1Vals = array_values(array_filter($sd['sts']['ahs'], fn ($v) => $v !== null));
                    $nh1 = ! empty($nh1Vals) ? round(array_sum($nh1Vals) / count($nh1Vals), 2) : null;
                    if ($nh1 !== null && $commit) {
                        NilaiMapelPilihanHarian::updateOrCreate(
                            ['siswa_id' => $siswaId, 'mapel_pilihan_id' => $mapil->id, 'target_periode' => '9M1'],
                            ['nilai' => $nh1]
                        );
                    }

                    $nh2 = null;
                    if (! $sd['sas']['is_placeholder']) {
                        $nh2Vals = array_values(array_filter($sd['sas']['ahs'], fn ($v) => $v !== null));
                        $nh2 = ! empty($nh2Vals) ? round(array_sum($nh2Vals) / count($nh2Vals), 2) : null;
                        if ($nh2 !== null && $commit) {
                            NilaiMapelPilihanHarian::updateOrCreate(
                                ['siswa_id' => $siswaId, 'mapel_pilihan_id' => $mapil->id, 'target_periode' => '9M2'],
                                ['nilai' => $nh2]
                            );
                        }
                    }

                    $stsVal = $sd['sts']['exam'];
                    $sasVal = $sd['sas']['is_placeholder'] ? null : $sd['sas']['exam'];
                    if ($stsVal !== null) {
                        $stsFill++;
                    }
                    if ($sasVal !== null) {
                        $sasFill++;
                    }
                    if ($stsVal !== null || $sasVal !== null) {
                        $this->stats['mapil_sumatif_saved']++;
                        if ($commit) {
                            NilaiMapelPilihanSumatif::updateOrCreate(
                                ['mapel_pilihan_id' => $mapil->id, 'siswa_id' => $siswaId, 'semester_id' => $semester->id],
                                ['sts_1' => $stsVal, 'sas' => $sasVal]
                            );
                        }
                    }

                    $resB1 = $this->calculator->calculate9MBlock($tpScores, $nh1, $stsVal, $kkm, $tpsB1, null, $settings, true);
                    $resB2 = $this->calculator->calculate9MBlock($tpScores, $nh2, $sasVal, $kkm, $tpsB2, null, $settings, true);
                    $resSem = $this->calculator->calculatePemerintahSemester($resB1, $resB2, $tpScores, $allTps, $kkm, $settings);

                    if ($resSem['nilai_akhir'] !== null) {
                        $naComp++;
                    }
                    $this->stats['mapil_akhir_saved']++;
                    if ($commit) {
                        NilaiMapelPilihanAkhir::updateOrCreate(
                            ['mapel_pilihan_id' => $mapil->id, 'siswa_id' => $siswaId, 'semester_id' => $semester->id],
                            [
                                'nilai_akhir' => $resSem['nilai_akhir'],
                                'predikat' => $resSem['predikat'],
                                'status' => $resSem['status'],
                                'deskripsi_tertinggi' => $resSem['deskripsi_tertinggi'],
                                'deskripsi_terendah' => $resSem['deskripsi_terendah'],
                                'data_9m' => ['9M1' => $resB1, '9M2' => $resB2],
                            ]
                        );
                    }
                }

                $this->stats['subject_summary']["{$tingkat} | MP:{$kode}"] = [
                    'students' => count($bucket['students']),
                    'sts_filled' => $stsFill,
                    'sas_filled' => $sasFill,
                    'na_sem_computed' => $naComp,
                    'tp_9m1' => $tpsB1->count(),
                    'tp_9m2' => $tpsB2->count(),
                ];
            }

            // 3. Proses Seni Budaya (Kelas X saja)
            $sbStsFill = 0;
            $sbSasFill = 0;
            $sbNaComp = 0;
            foreach ($senbudRows as $siswaId => $sd) {
                $anggota = $senbudBySiswa->get($siswaId);
                if (! $anggota) {
                    continue;
                }
                $fmt1 = array_values(array_filter($sd['sts']['formatifs'], fn ($v) => $v !== null));
                $ah1 = array_values(array_filter($sd['sts']['ahs'], fn ($v) => $v !== null));
                $stsVal = $sd['sts']['exam'];
                $naSts = null;
                if (! empty($fmt1) && ! empty($ah1) && $stsVal !== null) {
                    $naSts = round((array_sum($fmt1) / count($fmt1)) * 0.4 + (array_sum($ah1) / count($ah1)) * 0.3 + $stsVal * 0.3, 2);
                    $sbStsFill++;
                }

                $sasVal = $sd['sas']['is_placeholder'] ? null : $sd['sas']['exam'];
                $naSas = null;
                if (! $sd['sas']['is_placeholder'] && $sasVal !== null) {
                    $fmt2 = array_values(array_filter($sd['sas']['formatifs'], fn ($v) => $v !== null));
                    $ah2 = array_values(array_filter($sd['sas']['ahs'], fn ($v) => $v !== null));
                    if (! empty($fmt2) && ! empty($ah2)) {
                        $naSas = round((array_sum($fmt2) / count($fmt2)) * 0.4 + (array_sum($ah2) / count($ah2)) * 0.3 + $sasVal * 0.3, 2);
                        $sbSasFill++;
                    }
                }

                $naSem = ($naSts !== null && $naSas !== null) ? round(($naSts + $naSas) / 2, 0) : null;
                if ($naSem !== null) {
                    $sbNaComp++;
                }

                $this->stats['senbud_updated']++;
                if ($commit) {
                    $sbTpSas = SeniBudayaTp::where('seni_budaya_id', $anggota->seni_budaya_id)
                        ->where('semester_id', $semester->id)
                        ->where('target_asesmen', 'SAS')
                        ->first();
                    $descEvals = $anggota->deskripsi_evaluations ?? [];
                    $descTinggi = null;
                    if ($naSem !== null && $sbTpSas) {
                        $clean = lcfirst(rtrim(preg_replace('/^(Peserta didik mampu|Siswa mampu|Murid mampu|Murid dapat|Anak-anak mampu|Mampu|Dapat)\s+/i', '', trim((string) $sbTpSas->deskripsi)), '.'));
                        $prefix = $naSem >= 90 ? 'Menunjukkan penguasaan yang sangat baik dalam ' : ($naSem >= 80 ? 'Menunjukkan penguasaan yang baik dalam ' : ($naSem >= 75 ? 'Cukup menguasai dalam ' : 'Perlu bimbingan dalam '));
                        $descTinggi = $prefix . $clean . '.';
                        $descEvals['SAS'] = ['deskripsi_tertinggi' => $descTinggi, 'deskripsi_terendah' => ''];
                    }

                    $anggota->update([
                        'sts_1' => $stsVal,
                        'nilai_akhir_sts_1' => $naSts,
                        'sas' => $sasVal,
                        'nilai_akhir_sas' => $naSas,
                        'nilai_akhir' => $naSem,
                        'deskripsi_tertinggi' => $descTinggi,
                        'deskripsi_evaluations' => $descEvals,
                    ]);
                }
            }
            $this->stats['subject_summary']['X | SENI'] = [
                'students' => count($senbudRows),
                'sts_filled' => $sbStsFill,
                'sas_filled' => $sbSasFill,
                'na_sem_computed' => $sbNaComp,
                'tp_9m1' => 1,
                'tp_9m2' => 1,
            ];

            // 4. Update Ekstrakurikuler SAS (hanya jika nilai SAS terisi)
            $updImport = app(UpdSenbudMasterImportService::class);
            $ekskulSvc = app(EkstrakurikulerService::class);
            foreach ($ekskulSasRows as $er) {
                $norm = $updImport->normalizeUpdName($er['upd_nama']);
                $parsed = $updImport->parseScoreOrPredikat($er['sas_raw']);
                if (! $norm || ! $parsed['present'] || ! $parsed['valid']) {
                    continue;
                }
                $anggota = EkstrakurikulerAnggota::with('ekstrakurikuler')
                    ->where('siswa_id', $er['siswa_id'])
                    ->where('semester_id', $semester->id)
                    ->whereHas('ekstrakurikuler', fn ($q) => $q->where('nama', $norm['nama']))
                    ->first();
                if (! $anggota) {
                    continue;
                }
                $this->stats['ekskul_sas_updated']++;
                if ($commit) {
                    $evals = $anggota->evaluations ?? [];
                    $score = $parsed['numeric'] ?? EkstrakurikulerService::defaultScoreForPredikat($parsed['predikat'] ?? 'Baik');
                    $pred = $parsed['predikat'] ?? $ekskulSvc->resolvePredikatFromScore($score);
                    $evals['SAS'] = [
                        'asesmen' => $score,
                        'nilai_presensi' => (float) ($anggota->nilai_presensi ?? 100),
                        'nilai_akhir' => $score,
                        'nilai_huruf' => $pred,
                        'deskripsi' => "Menunjukkan partisipasi yang {$pred} dalam kegiatan {$norm['nama']}.",
                        'predikat_manual' => (bool) $parsed['is_manual'],
                    ];
                    $anggota->update([
                        'sas' => $score,
                        'nilai_angka' => $score,
                        'nilai_huruf' => $pred,
                        'deskripsi' => $evals['SAS']['deskripsi'],
                        'evaluations' => $evals,
                    ]);
                }
            }
        };

        if ($commit) {
            DB::transaction($process);
        } else {
            $process();
        }

        return [
            'stats' => $this->stats,
            'anomalies' => array_values(array_unique($this->anomalies)),
        ];
    }

    protected function loadWorkbookMetadata(ZipArchive $zip): void
    {
        $wbXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wbXml === false || $relsXml === false) {
            throw new \RuntimeException('Struktur XML workbook.xml tidak lengkap.');
        }

        $rels = simplexml_load_string($relsXml);
        $relMap = [];
        foreach ($rels->Relationship as $rel) {
            $relMap[(string) $rel['Id']] = 'xl/' . ltrim((string) $rel['Target'], '/');
        }

        $wb = simplexml_load_string($wbXml);
        $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $this->sheetPaths = [];
        foreach ($wb->xpath('//m:sheet') as $sheet) {
            $name = (string) $sheet['name'];
            $attrsR = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string) $attrsR['id'];
            if (isset($relMap[$rid])) {
                $this->sheetPaths[$name] = $relMap[$rid];
            }
        }
    }

    protected function loadSharedStrings(ZipArchive $zip): void
    {
        $this->sharedStrings = [];
        $idx = $zip->locateName('xl/sharedStrings.xml');
        if ($idx === false) {
            return;
        }

        $stream = $zip->getStream('xl/sharedStrings.xml');
        if (! $stream) {
            return;
        }

        $reader = new XMLReader();
        $xml = stream_get_contents($stream);
        fclose($stream);

        $reader->XML($xml);
        $inSi = false;
        $buf = '';
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $inSi = true;
                $buf = '';
            } elseif ($inSi && $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                $buf .= $reader->readString();
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'si') {
                $this->sharedStrings[] = $buf;
                $inSi = false;
            }
        }
        $reader->close();
    }

    /**
     * Streaming pembaca baris sheet XLSX -> mengembalikan [rowNum => [colIndex1Based => stringValue]].
     */
    protected function streamSheetRows(ZipArchive $zip, string $sheetName, ?int $maxRow = null, ?int $maxCol = null): array
    {
        $path = $this->sheetPaths[$sheetName] ?? null;
        if (! $path) {
            return [];
        }

        $xml = $zip->getFromName($path);
        if ($xml === false) {
            return [];
        }

        $rows = [];
        $reader = new XMLReader();
        $reader->XML($xml);
        $currentRow = null;
        $currentRowCells = [];

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $rNum = (int) $reader->getAttribute('r');
                if ($maxRow !== null && $rNum > $maxRow) {
                    break;
                }
                $currentRow = $rNum;
                $currentRowCells = [];
            } elseif ($currentRow !== null && $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'c') {
                $ref = (string) $reader->getAttribute('r');
                $colLetters = preg_replace('/\d+/', '', $ref);
                $colIdx = $this->colToIndex($colLetters);
                if ($maxCol !== null && $colIdx > $maxCol) {
                    continue;
                }
                $t = (string) $reader->getAttribute('t');
                if ($reader->isEmptyElement) {
                    continue;
                }
                $cellXml = $reader->readOuterXml();
                $val = $this->extractCellValueFromXml($cellXml, $t);
                if ($val !== null && $val !== '') {
                    $currentRowCells[$colIdx] = $val;
                }
            } elseif ($currentRow !== null && $reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                if (! empty($currentRowCells)) {
                    $rows[$currentRow] = $currentRowCells;
                }
                $currentRow = null;
            }
        }
        $reader->close();

        return $rows;
    }

    protected function extractCellValueFromXml(string $cellXml, string $type): ?string
    {
        if ($type === 'inlineStr') {
            if (preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $cellXml, $m)) {
                return html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            return null;
        }
        if (preg_match('/<v[^>]*>(.*?)<\/v>/s', $cellXml, $m)) {
            $raw = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            if ($type === 's') {
                return $this->sharedStrings[(int) $raw] ?? null;
            }
            return $raw;
        }
        return null;
    }

    protected function parseDeskripsiSheetTps(ZipArchive $zip, string $sheetName, string $tingkat): array
    {
        $rows = $this->streamSheetRows($zip, $sheetName, 120, 10);
        $result = [];

        $labelMap = [
            'PAIBP' => 'PAIBP',
            'PPS' => 'PDPS',
            'B INDO' => 'BIND',
            'PJOK' => 'PJOK',
            'SEJARAH' => 'SEJA',
            'BSUNDA' => 'SUNDA',
            'INFORMATIKA TJKT-HTL' => 'INFO_TJKT_HTL',
            'INFORMATIKA PPLG-PMN' => 'INFO_PPLG_PMN',
            'MTK' => 'MATE',
            'B INGGRIS' => 'BING',
            'PIPAS' => 'IPAS',
            'PPLG' => $tingkat === 'X' ? 'DPKR' : 'KKPP',
            'TJKT' => 'DPKT',
            'PMN' => $tingkat === 'X' ? 'DPKP' : 'KKPMN',
            'HTL' => $tingkat === 'X' ? 'DPKH' : 'KKHT',
            'PKK' => 'KIK',
            'BMW-MELANJUTKAN' => 'MEL-DN',
        ];

        $rowNums = array_keys($rows);
        sort($rowNums);
        $sections = [];
        $currentKey = null;

        foreach ($rowNums as $rn) {
            if ($rn <= 2) {
                continue;
            }
            $r = $rows[$rn];
            $colA = trim((string) ($r[1] ?? ''));
            $colAUpper = strtoupper(preg_replace('/\s+/', ' ', $colA));

            if ($colAUpper !== '' && $colAUpper !== 'PERLU BIMBINGAN DALAM' && isset($labelMap[$colAUpper])) {
                $currentKey = $labelMap[$colAUpper];
                if (! isset($sections[$currentKey])) {
                    $sections[$currentKey] = [];
                }
            } elseif ($colAUpper === 'SNBUD') {
                $currentKey = null;
                continue;
            }

            if ($currentKey !== null) {
                $tpRow = [];
                for ($c = 2; $c <= 5; $c++) {
                    $txt = $this->cleanTpText($r[$c] ?? '');
                    if ($txt !== '') {
                        $tpRow[] = $txt;
                    }
                }
                if (! empty($tpRow)) {
                    $sections[$currentKey][] = $tpRow;
                }
            }
        }

        // Pilih baris TP dengan deskripsi paling lengkap (menghindari judul singkat seperti "Normalisasi Data", "Layouting")
        foreach ($sections as $key => $candidateRows) {
            usort($candidateRows, function (array $a, array $b) {
                $lenA = array_sum(array_map('mb_strlen', $a));
                $lenB = array_sum(array_map('mb_strlen', $b));
                return $lenB <=> $lenA;
            });
            $result[$key] = $candidateRows[0] ?? [];
        }

        return $result;
    }

    protected function parseRaporSheetTps(ZipArchive $zip, string $sheetName, string $tingkat): array
    {
        $rows = $this->streamSheetRows($zip, $sheetName, 90, 26);
        $result = [];

        $commonMap = [
            'PENDIDIKAN AGAMA' => 'PAIBP',
            'PENDIDIKAN PANCASILA' => 'PDPS',
            'BAHASA INDONESIA' => 'BIND',
            'PENDIDIKAN JASMANI' => 'PJOK',
            'SEJARAH' => 'SEJA',
            'BAHASA SUNDA' => 'SUNDA',
            'MATEMATIKA' => 'MATE',
            'BAHASA INGGRIS' => 'BING',
            'INFORMATIKA' => 'INFO',
            'PROJEK ILMU PENGETAHUAN' => 'IPAS',
            'KREATIVITAS, INOVASI' => 'KIK',
        ];

        $branchMap = [
            'X TJKT' => 'DPKT',
            'X PPLG' => 'DPKR',
            'X PEMASARAN' => 'DPKP',
            'X PERHOTELAN' => 'DPKH',
            'XI PPLG' => 'KKPP',
            'XI PEMASARAN' => 'KKPMN',
            'XI PERHOTELAN' => 'KKHT',
            'KELAS BEKERJA PPLG' => 'BKR-PPLG',
            'KELAS BEKERJA PEMASARAN' => 'BKR-PMN',
            'KELAS BEKERJA PERHOTELAN' => 'BKR-HTL',
            'KELAS MELANJUTKAN LUAR NEGERI (AUSBILDUNG)' => 'MEL-LN',
            'KELAS MELANJUTKAN DALAM NEGERI' => 'MEL-DN',
        ];

        $currentCommon = null;
        $rowNums = array_keys($rows);
        sort($rowNums);

        foreach ($rowNums as $rn) {
            if ($rn < 11) {
                continue;
            }
            $r = $rows[$rn];
            $colA = trim((string) ($r[1] ?? ''));
            $colB = trim((string) ($r[2] ?? ''));

            if (stripos($colA, 'Kegiatan Ekstrakurikuler') !== false || stripos($colB, 'Kegiatan Ekstrakurikuler') !== false) {
                $currentCommon = null;
            } elseif ($colA !== '' && ! is_numeric($colA)) {
                $matched = null;
                $upperA = strtoupper($colA);
                foreach ($commonMap as $prefix => $kode) {
                    if (str_contains($upperA, $prefix)) {
                        $matched = $kode;
                        break;
                    }
                }
                $currentCommon = $matched;
            } elseif ($currentCommon !== null && is_numeric($colA) && $colB !== '') {
                $result[$currentCommon][] = $this->cleanTpText($colB);
            }

            // Lookup table cabang di kolom R (18) .. Z (26)
            $branchLabel = strtoupper(trim((string) ($r[18] ?? '')));
            if ($branchLabel !== '' && isset($branchMap[$branchLabel])) {
                $bKode = $branchMap[$branchLabel];
                $bTps = [];
                for ($c = 19; $c <= 26; $c++) {
                    $txt = $this->cleanTpText($r[$c] ?? '');
                    if ($txt !== '') {
                        $bTps[] = $txt;
                    }
                }
                if (! empty($bTps)) {
                    $result[$bKode] = $bTps;
                }
            }
        }

        return $result;
    }

    protected function parseKelasSheet(ZipArchive $zip, string $sheetName, string $tingkat): array
    {
        $rows = $this->streamSheetRows($zip, $sheetName, 200, 405);
        $r2 = $rows[2] ?? [];
        $r3 = $rows[3] ?? [];

        ksort($r2);
        $starts = array_values(array_filter(array_keys($r2), fn ($c) => $c >= 7));
        $blocks = [];

        foreach ($starts as $i => $startCol) {
            $header = trim((string) ($r2[$startCol] ?? ''));
            if ($header === '' || strtoupper($header) === 'PRAMUKA') {
                if (strtoupper($header) === 'PRAMUKA') {
                    break;
                }
                continue;
            }
            $nextStart = $starts[$i + 1] ?? ($startCol + 30);
            $endCol = $nextStart - 1;

            $fmtStarts = [];
            $sumStarts = [];
            $stsCols = [];
            $sasCols = [];
            for ($c = $startCol; $c <= $endCol; $c++) {
                $sub = strtoupper(trim((string) ($r3[$c] ?? '')));
                if (str_contains($sub, 'ASESMENT')) {
                    $fmtStarts[] = $c;
                } elseif ($sub === 'SUMATIF') {
                    $sumStarts[] = $c;
                } elseif ($sub === 'STS') {
                    $stsCols[] = $c;
                } elseif ($sub === 'SAS') {
                    $sasCols[] = $c;
                }
            }

            if (count($fmtStarts) >= 2 && count($sumStarts) >= 2 && ! empty($stsCols) && ! empty($sasCols)) {
                $blocks[] = [
                    'id' => count($blocks),
                    'header' => $header,
                    'sts' => [
                        'fmt_cols' => range($fmtStarts[0], $fmtStarts[0] + 3),
                        'ah_cols' => range($sumStarts[0], $sumStarts[0] + 1),
                        'exam_col' => $stsCols[0],
                    ],
                    'sas' => [
                        'fmt_cols' => range($fmtStarts[1], $fmtStarts[1] + 3),
                        'ah_cols' => range($sumStarts[1], $sumStarts[1] + 1),
                        'exam_col' => $sasCols[0],
                    ],
                ];
            }
        }

        // Deteksi kolom UPD 1/2 SAS
        $updCols = [];
        foreach ($r2 as $col => $title) {
            $u = strtoupper(trim((string) $title));
            if ($u === 'UPD 1') $updCols['upd1'] = $col;
            if ($u === 'NILAI 1 (SAS)') $updCols['sas1'] = $col;
            if ($u === 'UPD 2') $updCols['upd2'] = $col;
            if ($u === 'NILAI 2 (SAS)') $updCols['sas2'] = $col;
        }

        $students = [];
        foreach ($rows as $rNum => $r) {
            if ($rNum < 6) {
                continue;
            }
            $nis = $this->normalizeNipd($r[2] ?? '');
            $nama = trim((string) ($r[3] ?? ''));
            if ($nis === '' || ! ctype_digit($nis) || strlen($nis) < 5) {
                continue;
            }

            $blockData = [];
            foreach ($blocks as $block) {
                $blockData[$block['id']] = [
                    'sts' => [
                        'fmt' => array_map(fn ($c) => $r[$c] ?? null, $block['sts']['fmt_cols']),
                        'ah' => array_map(fn ($c) => $r[$c] ?? null, $block['sts']['ah_cols']),
                        'exam' => $r[$block['sts']['exam_col']] ?? null,
                    ],
                    'sas' => [
                        'fmt' => array_map(fn ($c) => $r[$c] ?? null, $block['sas']['fmt_cols']),
                        'ah' => array_map(fn ($c) => $r[$c] ?? null, $block['sas']['ah_cols']),
                        'exam' => $r[$block['sas']['exam_col']] ?? null,
                    ],
                ];
            }

            $updSas = [];
            if (isset($updCols['upd1'], $updCols['sas1'])) {
                $updSas[] = ['nama' => trim((string) ($r[$updCols['upd1']] ?? '')), 'sas' => trim((string) ($r[$updCols['sas1']] ?? ''))];
            }
            if (isset($updCols['upd2'], $updCols['sas2'])) {
                $updSas[] = ['nama' => trim((string) ($r[$updCols['upd2']] ?? '')), 'sas' => trim((string) ($r[$updCols['sas2']] ?? ''))];
            }

            $students[$rNum] = [
                'nis' => $nis,
                'nama' => $nama,
                'blocks' => $blockData,
                'upd_sas' => $updSas,
            ];
        }

        return [
            'blocks' => $blocks,
            'students' => $students,
        ];
    }

    protected function resolveBlockTarget(string $header, string $tingkat, string $jurusanKode): ?array
    {
        $h = strtoupper(trim($header));

        if (str_contains($h, 'PEMBELAJARAN BERBASIS PROYEK')) {
            return null;
        }
        if (str_contains($h, 'PENDIDIKAN AGAMA')) {
            return ['type' => 'mapel', 'kode' => 'PAIBP'];
        }
        if (str_contains($h, 'PENDIDIKAN PANCASILA')) {
            return ['type' => 'mapel', 'kode' => 'PDPS'];
        }
        if (str_contains($h, 'BAHASA INDONESIA')) {
            return ['type' => 'mapel', 'kode' => 'BIND'];
        }
        if (str_contains($h, 'PJOK') || str_contains($h, 'OLAHRAGA')) {
            return ['type' => 'mapel', 'kode' => 'PJOK'];
        }
        if (str_contains($h, 'BAHASA SUNDA')) {
            return ['type' => 'mapel', 'kode' => 'SUNDA'];
        }
        if (str_contains($h, 'SEJARAH')) {
            return ['type' => 'mapel', 'kode' => 'SEJA'];
        }
        if (str_contains($h, 'MATEMATIKA')) {
            return ['type' => 'mapel', 'kode' => 'MATE'];
        }
        if (str_contains($h, 'BAHASA INGGRIS')) {
            return ['type' => 'mapel', 'kode' => 'BING'];
        }
        if (str_contains($h, 'INFORMATIKA')) {
            return ['type' => 'mapel', 'kode' => 'INFO'];
        }
        if (str_contains($h, 'PROYEK IPAS')) {
            return ['type' => 'mapel', 'kode' => 'IPAS'];
        }
        if (str_contains($h, 'KREATIVITAS') || str_contains($h, '(KIK)')) {
            return $tingkat === 'XI' ? ['type' => 'mapel', 'kode' => 'KIK'] : null;
        }
        if (str_contains($h, 'DASAR PROGRAM KEAHLIAN')) {
            $map = ['PPLG' => 'DPKR', 'TJKT' => 'DPKT', 'PMN' => 'DPKP', 'HTL' => 'DPKH'];
            return isset($map[$jurusanKode]) ? ['type' => 'mapel', 'kode' => $map[$jurusanKode]] : null;
        }
        if (str_contains($h, 'KONSENTRASI KEAHLIAN')) {
            $map = ['PPLG' => 'KKPP', 'PMN' => 'KKPMN', 'HTL' => 'KKHT'];
            return isset($map[$jurusanKode]) ? ['type' => 'mapel', 'kode' => $map[$jurusanKode]] : null;
        }
        if (str_contains($h, 'SENI BUDAYA')) {
            return $tingkat === 'X' ? ['type' => 'senbud'] : null;
        }
        if ($h === 'KKA') {
            return $tingkat === 'X' ? ['type' => 'mapil_kka'] : null;
        }
        if (str_contains($h, 'MAPEL PILIHAN')) {
            return $tingkat === 'XI' ? ['type' => 'mapil_xi'] : null;
        }

        return null;
    }

    protected function extractPeriodScores(array $raw, string $sheet, int $row, string $nis, string $header, bool $detectPlaceholder): array
    {
        $fmt = [];
        foreach ($raw['fmt'] as $i => $v) {
            $fmt[$i] = $this->parseNumericCell($v, $sheet, $row, $nis, $header, "FMT" . ($i + 1));
        }
        $ah = [];
        foreach ($raw['ah'] as $i => $v) {
            $ah[$i] = $this->parseNumericCell($v, $sheet, $row, $nis, $header, "AH" . ($i + 1));
        }
        $exam = $this->parseNumericCell($raw['exam'], $sheet, $row, $nis, $header, $detectPlaceholder ? 'SAS' : 'STS');

        $isPlaceholder = false;
        if ($detectPlaceholder && $exam === null) {
            $nonNull = array_merge(
                array_values(array_filter($fmt, fn ($x) => $x !== null)),
                array_values(array_filter($ah, fn ($x) => $x !== null))
            );
            if (! empty($nonNull) && count(array_filter($nonNull, fn ($x) => abs($x - 75.0) < 0.001)) === count($nonNull)) {
                $isPlaceholder = true;
            }
        }

        return [
            'formatifs' => $fmt,
            'ahs' => $ah,
            'exam' => $exam,
            'is_placeholder' => $isPlaceholder,
        ];
    }

    protected function parseNumericCell(mixed $val, string $sheet, int $row, string $nis, string $header, string $field): ?float
    {
        if ($val === null) {
            return null;
        }
        $s = trim((string) $val);
        if ($s === '' || $s === '-') {
            return null;
        }
        if (preg_match('/^#(DIV\/0!|REF!|N\/A|VALUE!|ERROR!|NAME\?|NUM!)/i', $s)) {
            $this->stats['formula_errors_count']++;
            if (count($this->stats['formula_errors_sample']) < 30) {
                $this->stats['formula_errors_sample'][] = "{$sheet} R{$row} NIS {$nis} [{$header}] {$field}: {$s}";
            }
            return null;
        }
        $normalized = str_replace(',', '.', $s);
        if (! is_numeric($normalized)) {
            return null;
        }
        $num = (float) $normalized;
        if ($num < 0 || $num > 100) {
            return null;
        }
        return round($num, 2);
    }

    protected function lookupTps(array $map, string $kode, string $jurusanKode): array
    {
        if ($kode === 'INFO') {
            if (in_array($jurusanKode, ['TJKT', 'HTL'], true) && isset($map['INFO_TJKT_HTL'])) {
                return $map['INFO_TJKT_HTL'];
            }
            if (in_array($jurusanKode, ['PPLG', 'PMN'], true) && isset($map['INFO_PPLG_PMN'])) {
                return $map['INFO_PPLG_PMN'];
            }
        }
        return $map[$kode] ?? [];
    }

    protected function highestFilledIndex(array $arr): int
    {
        $max = 0;
        foreach ($arr as $idx => $val) {
            if ($val !== null) {
                $max = max($max, $idx + 1);
            }
        }
        return $max;
    }

    protected function cleanTpText(?string $raw): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string) $raw));
        if ($t === '') {
            return '';
        }
        $replacements = [
            'ag:ama' => 'agama',
            'Menga:nalisis' => 'Menganalisis',
            'menga:nalisis' => 'menganalisis',
            'jauah' => 'jauh',
            'penulsan' => 'penulisan',
            'interkuartil dan interkuartil' => 'jangkauan interkuartil',
            'menjelaskaln' => 'menjelaskan',
        ];
        return str_ireplace(array_keys($replacements), array_values($replacements), $t);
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

    protected function colToIndex(string $letters): int
    {
        $num = 0;
        $letters = strtoupper($letters);
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $num = $num * 26 + (ord($letters[$i]) - 64);
        }
        return $num;
    }
}
