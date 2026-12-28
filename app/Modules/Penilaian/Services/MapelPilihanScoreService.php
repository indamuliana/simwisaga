<?php

namespace App\Modules\Penilaian\Services;

use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use Illuminate\Support\Collection;

class MapelPilihanScoreService
{
    protected PenilaianScoreCalculator $calculator;

    public function __construct(?PenilaianScoreCalculator $calculator = null)
    {
        $this->calculator = $calculator ?: new PenilaianScoreCalculator();
    }

    /**
     * Hitung dan simpan rekap nilai akhir Mapel Pilihan untuk seluruh anggota siswa
     */
    public function calculateAndSaveRekap(MapelPilihan $mapelPilihan, Semester $semester): Collection
    {
        $kkm = (float) ($mapelPilihan->kkm_default ?? 75);
        $isGenap = str_contains(strtolower($semester->semester), 'genap');

        $block1Key = $isGenap ? '9M3' : '9M1';
        $block2Key = $isGenap ? '9M4' : '9M2';

        // Ambil Tujuan Pembelajaran untuk Mapel Pilihan dan Semester ini
        $allTps = MapelPilihanTp::where('mapel_pilihan_id', $mapelPilihan->id)
            ->where('semester_id', $semester->id)
            ->orderBy('urutan')
            ->get();

        $tpsBlock1 = $allTps->filter(fn($tp) => ($tp->target_periode === $block1Key) || empty($tp->target_periode));
        $tpsBlock2 = $allTps->filter(fn($tp) => $tp->target_periode === $block2Key);

        // Ambil seluruh siswa anggota aktif
        $anggotas = MapelPilihanAnggota::with('siswa')
            ->where('mapel_pilihan_id', $mapelPilihan->id)
            ->where('status', 'aktif')
            ->get();

        $siswaIds = $anggotas->pluck('siswa_id')->all();

        // Formatif
        $formatifs = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapelPilihan->id)
            ->where('semester_id', $semester->id)
            ->whereIn('siswa_id', $siswaIds)
            ->get()
            ->groupBy('siswa_id');

        // Nilai Harian (NH)
        $nhRecords = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $mapelPilihan->id)
            ->whereIn('siswa_id', $siswaIds)
            ->get()
            ->groupBy('siswa_id');

        // Sumatif
        $sumatifs = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $mapelPilihan->id)
            ->where('semester_id', $semester->id)
            ->whereIn('siswa_id', $siswaIds)
            ->get()
            ->keyBy('siswa_id');

        // Rekap lama
        $existingAkhirs = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $mapelPilihan->id)
            ->where('semester_id', $semester->id)
            ->whereIn('siswa_id', $siswaIds)
            ->get()
            ->keyBy('siswa_id');

        $computedResults = collect();
        $settings = PengaturanPenilaian::getActive();

        foreach ($anggotas as $anggota) {
            $siswaId = $anggota->siswa_id;
            $existingNa = $existingAkhirs->get($siswaId);
            $currentData9m = $existingNa?->data_9m ?? [];

            $sFormatifs = $formatifs->get($siswaId, collect());
            $sFormatifTpMap = [];
            foreach ($sFormatifs as $f) {
                if ($f->mapel_pilihan_tp_id) {
                    $sFormatifTpMap[$f->mapel_pilihan_tp_id] = $f->nilai;
                } elseif ($f->kode_ah) {
                    $matchingTp = $allTps->firstWhere('kode_ah', $f->kode_ah);
                    if ($matchingTp) {
                        $sFormatifTpMap[$matchingTp->id] = $f->nilai;
                    }
                }
            }

            // NH
            $sNhs = $nhRecords->get($siswaId, collect())->keyBy('target_periode');
            $nh1 = $sNhs->get($block1Key)?->nilai ?? 100.0;
            $nh2 = $sNhs->get($block2Key)?->nilai ?? 100.0;

            // Sumatif
            $siswaSumatif = $sumatifs->get($siswaId);
            $sumatifVal1 = $isGenap ? $siswaSumatif?->sts_2 : $siswaSumatif?->sts_1;
            $sumatifVal2 = $isGenap ? $siswaSumatif?->sat : $siswaSumatif?->sas;

            // Evaluasi Blok 1
            $resBlock1 = $this->calculator->calculate9MBlock(
                $sFormatifTpMap,
                $nh1,
                $sumatifVal1,
                $kkm,
                $tpsBlock1,
                $currentData9m[$block1Key]['deskripsi_manual'] ?? null,
                $settings
            );

            // Evaluasi Blok 2
            $resBlock2 = $this->calculator->calculate9MBlock(
                $sFormatifTpMap,
                $nh2,
                $sumatifVal2,
                $kkm,
                $tpsBlock2,
                $currentData9m[$block2Key]['deskripsi_manual'] ?? null,
                $settings
            );

            $currentData9m[$block1Key] = $resBlock1;
            $currentData9m[$block2Key] = $resBlock2;

            // Semester
            $semResult = $this->calculator->calculateSemester($resBlock1, $resBlock2, $kkm, $settings);

            $na = NilaiMapelPilihanAkhir::updateOrCreate(
                [
                    'mapel_pilihan_id' => $mapelPilihan->id,
                    'siswa_id' => $siswaId,
                    'semester_id' => $semester->id,
                ],
                [
                    'nilai_akhir' => $semResult['nilai_akhir'],
                    'predikat' => $semResult['predikat'],
                    'status' => $semResult['status'],
                    'deskripsi_tertinggi' => $semResult['deskripsi_tertinggi'] ?? ($resBlock2['deskripsi_tertinggi'] ?: $resBlock1['deskripsi_tertinggi']),
                    'deskripsi_terendah' => $semResult['deskripsi_terendah'] ?? ($resBlock2['deskripsi_terendah'] ?: $resBlock1['deskripsi_terendah']),
                    'deskripsi_manual' => $resBlock2['deskripsi_manual'] ?: $resBlock1['deskripsi_manual'],
                    'data_9m' => $currentData9m,
                ]
            );

            $computedResults->put($siswaId, $na);
        }

        return $computedResults;
    }

    /**
     * Mengambil seluruh data nilai Mapel Pilihan untuk satu siswa pada Rapor Wikrama (9 Minggu)
     */
    public function getStudentRecordsForWikrama(Siswa $siswa, Semester $semester, string $periodKey): Collection
    {
        $taId = $semester->tahun_ajaran_id;

        $anggotas = MapelPilihanAnggota::with('mapelPilihan')
            ->where('siswa_id', $siswa->id)
            ->where('status', 'aktif')
            ->where(function ($q) use ($taId) {
                $q->where('tahun_ajaran_id', $taId)
                  ->orWhereNull('tahun_ajaran_id');
            })
            ->get();

        if ($anggotas->isEmpty()) {
            return collect();
        }

        $isGenap = str_contains(strtolower($semester->semester), 'genap');
        $normKey = match (strtoupper(trim($periodKey))) {
            '9M1', 'STS 1', 'PTS 1' => '9M1',
            '9M2', 'SAS', 'PAS 1' => '9M2',
            '9M3', 'STS 2', 'PTS 2' => '9M3',
            '9M4', 'SAT', 'PAT', 'PAS 2' => '9M4',
            default => $isGenap ? '9M3' : '9M1',
        };

        $rows = collect();
        $settings = PengaturanPenilaian::getActive();

        foreach ($anggotas as $anggota) {
            $mapil = $anggota->mapelPilihan;
            if (!$mapil || !$mapil->is_active) {
                continue;
            }

            $kkm = (float) ($mapil->kkm_default ?? 75);

            // TPs untuk periode ini
            $tps = MapelPilihanTp::where('mapel_pilihan_id', $mapil->id)
                ->where('semester_id', $semester->id)
                ->where(function ($q) use ($normKey) {
                    $q->where('target_periode', $normKey)
                      ->orWhereNull('target_periode');
                })
                ->orderBy('urutan')
                ->get();

            // Formatif
            $formatifs = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapil->id)
                ->where('siswa_id', $siswa->id)
                ->where('semester_id', $semester->id)
                ->get();

            $tpScoresMap = [];
            $tpList = [];
            foreach ($tps as $tp) {
                $f = $formatifs->firstWhere('mapel_pilihan_tp_id', $tp->id);
                if (!$f && $tp->kode_ah) {
                    $f = $formatifs->firstWhere('kode_ah', $tp->kode_ah);
                }
                $val = $f?->nilai;
                $score = ($val !== null && $val !== '' && is_numeric($val)) ? (float) $val : null;
                $tpScoresMap[$tp->id] = $score;
                $tpList[] = (object) [
                    'kode' => $tp->kode_tp ?: 'TP',
                    'deskripsi' => $tp->deskripsi_tp ?: $tp->lingkup_materi,
                    'score' => $score,
                ];
            }

            // NH
            $nhRecord = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $mapil->id)
                ->where('siswa_id', $siswa->id)
                ->where('target_periode', $normKey)
                ->first();
            $nhVal = $nhRecord ? (float) $nhRecord->nilai : 100.0;

            // Sumatif
            $sumatifRecord = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $mapil->id)
                ->where('siswa_id', $siswa->id)
                ->where('semester_id', $semester->id)
                ->first();

            $sumatifVal = match ($normKey) {
                '9M1' => $sumatifRecord?->sts_1 !== null ? (float) $sumatifRecord->sts_1 : null,
                '9M2' => $sumatifRecord?->sas !== null ? (float) $sumatifRecord->sas : null,
                '9M3' => $sumatifRecord?->sts_2 !== null ? (float) $sumatifRecord->sts_2 : null,
                '9M4' => $sumatifRecord?->sat !== null ? (float) $sumatifRecord->sat : null,
                default => null,
            };

            // Ambil dari NilaiAkhir jika sudah ada
            $na = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $mapil->id)
                ->where('siswa_id', $siswa->id)
                ->where('semester_id', $semester->id)
                ->first();

            $block9M = $na?->data_9m[$normKey] ?? null;

            if ($block9M) {
                $calcResult = $block9M;
            } else {
                $calcResult = $this->calculator->calculate9MBlock(
                    $tpScoresMap,
                    $nhVal,
                    $sumatifVal,
                    $kkm,
                    $tps,
                    null,
                    $settings
                );
            }

            $mapelObj = new Mapel([
                'id' => 'mapil_' . $mapil->id,
                'kode' => $mapil->kode,
                'nama' => $mapil->nama,
                'kkm_default' => $kkm,
                'urutan' => 100 + $mapil->id,
            ]);

            $rows->push((object) [
                'is_seni' => false,
                'is_mapil' => true,
                'mapil_id' => $mapil->id,
                'mapel' => $mapelObj,
                'mapel_nama' => $mapil->nama,
                'kkm' => $kkm,
                'status' => $calcResult['status'] ?? 'belum_lengkap',
                'kelompok' => null,
                'kelompok_kode' => 'C',
                'kelompok_nama' => 'Mata Pelajaran Pilihan',
                'kelompok_urutan' => 3,
                'mapel_urutan' => 100 + $mapil->id,
                'tps' => $tpList,
                'rata_tp' => $calcResult['rata_tp'] ?? null,
                'nh' => $calcResult['nh'] ?? $nhVal,
                'sumatif' => $calcResult['sumatif'] ?? $sumatifVal,
                'nilai_akhir' => $calcResult['nilai_akhir'] ?? null,
                'predikat' => $calcResult['predikat'] ?? $this->calculator->resolvePredikat($calcResult['nilai_akhir'] ?? null, $kkm, $settings),
                'deskripsi_tertinggi' => $calcResult['deskripsi_tertinggi'] ?? '',
                'deskripsi_terendah' => $calcResult['deskripsi_terendah'] ?? '',
                'deskripsi_manual' => $calcResult['deskripsi_manual'] ?? null,
                'narasi_capaian' => $calcResult['narasi_capaian'] ?? '',
            ]);
        }

        return $rows;
    }

    /**
     * Mengambil seluruh data nilai Mapel Pilihan untuk satu siswa pada Rapor Pemerintah (Semester)
     */
    public function getStudentRecordsForPemerintah(Siswa $siswa, Semester $semester, ?array $preloaded = null): Collection
    {
        if ($preloaded !== null) {
            $anggotas = $preloaded['anggotas']->get($siswa->id, collect());
        } else {
            $taId = $semester->tahun_ajaran_id;
            $anggotas = MapelPilihanAnggota::with('mapelPilihan')
                ->where('siswa_id', $siswa->id)
                ->where('status', 'aktif')
                ->where(function ($q) use ($taId) {
                    $q->where('tahun_ajaran_id', $taId)
                      ->orWhereNull('tahun_ajaran_id');
                })
                ->get();
        }

        if ($anggotas->isEmpty()) {
            return collect();
        }

        $rows = collect();
        $settings = PengaturanPenilaian::getActive();
        $isGenap = str_contains(strtolower((string) $semester->semester), 'genap');
        $b1Key = $isGenap ? '9M3' : '9M1';
        $b2Key = $isGenap ? '9M4' : '9M2';

        foreach ($anggotas as $anggota) {
            $mapil = $anggota->mapelPilihan;
            if (!$mapil || !$mapil->is_active) {
                continue;
            }

            $kkm = (float) ($mapil->kkm_default ?? 75);
            $pairKey = "{$siswa->id}_{$mapil->id}";

            if ($preloaded !== null) {
                $na = $preloaded['akhirs']->get($pairKey);
                $allTps = $preloaded['tps']->get($mapil->id, collect());
                $formatifs = $preloaded['formatifs']->get($pairKey, collect());
                $sumatifRecord = $preloaded['sumatifs']->get($pairKey);
                $nhRecords = $preloaded['harians']->get($pairKey, collect())->keyBy('target_periode');
            } else {
                $na = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $semester->id)
                    ->first();

                $allTps = MapelPilihanTp::where('mapel_pilihan_id', $mapil->id)
                    ->where('semester_id', $semester->id)
                    ->orderBy('urutan')
                    ->get();

                $formatifs = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $semester->id)
                    ->get();

                $sumatifRecord = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswa->id)
                    ->where('semester_id', $semester->id)
                    ->first();

                $nhRecords = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswa->id)
                    ->get()
                    ->keyBy('target_periode');
            }

            $tpsBlock1 = $allTps->filter(fn ($tp) => ($tp->target_periode === $b1Key) || empty($tp->target_periode))->values();
            $tpsBlock2 = $allTps->filter(fn ($tp) => $tp->target_periode === $b2Key)->values();

            $tpScoresMap = [];
            foreach ($formatifs as $f) {
                if ($f->nilai === null || !is_numeric($f->nilai)) {
                    continue;
                }
                if ($f->mapel_pilihan_tp_id) {
                    $tpScoresMap[$f->mapel_pilihan_tp_id] = (float) $f->nilai;
                } elseif ($f->kode_ah) {
                    $matchingTp = $allTps->firstWhere('kode_ah', $f->kode_ah);
                    if ($matchingTp) {
                        $tpScoresMap[$matchingTp->id] = (float) $f->nilai;
                    }
                }
            }

            $sum1 = $sumatifRecord ? ($isGenap ? $sumatifRecord->sts_2 : $sumatifRecord->sts_1) : null;
            $sum2 = $sumatifRecord ? ($isGenap ? $sumatifRecord->sat : $sumatifRecord->sas) : null;
            $sum1Val = ($sum1 !== null && is_numeric($sum1)) ? (float) $sum1 : null;
            $sum2Val = ($sum2 !== null && is_numeric($sum2)) ? (float) $sum2 : null;

            $nh1 = $nhRecords->get($b1Key)?->nilai;
            $nh2 = $nhRecords->get($b2Key)?->nilai;
            $nh1Val = ($nh1 !== null && is_numeric($nh1)) ? (float) $nh1 : null;
            $nh2Val = ($nh2 !== null && is_numeric($nh2)) ? (float) $nh2 : null;

            $scoreSem = null;
            $status = 'belum_lengkap';
            $predikat = 'Belum Lengkap';
            $descTinggi = '';
            $descRendah = '';
            $descManual = $na?->deskripsi_manual;

            if (!empty($tpScoresMap) || $sum1Val !== null || $sum2Val !== null) {
                $resB1 = $this->calculator->calculate9MBlock($tpScoresMap, $nh1Val, $sum1Val, $kkm, $tpsBlock1, null, $settings, true);
                $resB2 = $this->calculator->calculate9MBlock($tpScoresMap, $nh2Val, $sum2Val, $kkm, $tpsBlock2, null, $settings, true);
                $resSem = $this->calculator->calculatePemerintahSemester($resB1, $resB2, $tpScoresMap, $allTps, $kkm, $settings);

                if ($resSem['nilai_akhir'] !== null) {
                    $scoreSem = $resSem['nilai_akhir'];
                    $status = $resSem['status'];
                    $predikat = $resSem['predikat'];
                    $descTinggi = $resSem['deskripsi_tertinggi'];
                    $descRendah = $resSem['deskripsi_terendah'];
                } elseif ($na && $na->nilai_akhir !== null && $sum2Val !== null) {
                    // Fallback bila TP blok 2 belum didefinisikan namun rekap akhir sudah tersimpan valid
                    $scoreSem = (float) $na->nilai_akhir;
                    $status = $na->status ?? 'kompeten';
                    $predikat = $na->predikat ?? $this->calculator->resolvePredikat($scoreSem, $kkm, $settings);
                    $descTinggi = (string) ($na->deskripsi_tertinggi ?? '');
                    $descRendah = (string) ($na->deskripsi_terendah ?? '');
                }
            } elseif ($na && $na->nilai_akhir !== null) {
                $scoreSem = (float) $na->nilai_akhir;
                $status = $na->status ?? 'kompeten';
                $predikat = $na->predikat ?? $this->calculator->resolvePredikat($scoreSem, $kkm, $settings);
                $descTinggi = (string) ($na->deskripsi_tertinggi ?? '');
                $descRendah = (string) ($na->deskripsi_terendah ?? '');
            }

            $mapelObj = new Mapel([
                'id' => 'mapil_' . $mapil->id,
                'kode' => $mapil->kode,
                'nama' => $mapil->nama,
                'kkm_default' => $kkm,
                'urutan' => 900 + $mapil->id,
            ]);

            $rows->push((object) [
                'is_seni' => false,
                'is_mapil' => true,
                'mapil_id' => $mapil->id,
                'mapel' => $mapelObj,
                'mapel_nama' => $mapil->nama,
                'kkm' => $kkm,
                'status' => $status,
                'kelompok' => null,
                'kelompok_kode' => 'B',
                'kelompok_nama' => 'Muatan Kejuruan',
                'kelompok_urutan' => 2,
                'mapel_urutan' => 900 + $mapil->id,
                'nilai_akhir' => $scoreSem,
                'predikat' => $predikat,
                'deskripsi_tertinggi' => $descTinggi,
                'deskripsi_terendah' => $descRendah,
                'deskripsi_manual' => $descManual,
            ]);
        }

        return $rows;
    }

    /**
     * Lengkapi 4 TP semester 1 (TP 3 & TP 4 pada 9M2) dan nilai rentang 75-80
     * untuk Mapel Pilihan tingkat XI secara idempoten.
     *
     * @return array<string, array{tp_added: int, students_updated: int}>
     */
    public function syncAndCompleteSemester1(
        Semester $semester,
        array $targetKodes = ['MEL-LN', 'BKR-PMN', 'BKR-HTL', 'BKR-PPLG']
    ): array {
        $tpBlueprints = $this->xiExtraTpBlueprints();
        $summary = [];

        $mapils = MapelPilihan::where('tahun_ajaran_id', $semester->tahun_ajaran_id)
            ->whereIn('kode', $targetKodes)
            ->orderBy('id')
            ->get();

        foreach ($mapils as $mapil) {
            $kode = strtoupper((string) $mapil->kode);
            $kkm = max(75.0, (float) ($mapil->kkm_default ?? 75));
            $tpAdded = 0;

            foreach ($tpBlueprints[$kode] ?? [] as $tpDef) {
                $existing = MapelPilihanTp::where('mapel_pilihan_id', $mapil->id)
                    ->where('semester_id', $semester->id)
                    ->where('urutan', $tpDef['urutan'])
                    ->first();

                if (! $existing) {
                    MapelPilihanTp::create([
                        'mapel_pilihan_id' => $mapil->id,
                        'semester_id' => $semester->id,
                        'kode_tp' => $tpDef['kode_tp'],
                        'lingkup_materi' => $tpDef['lingkup_materi'],
                        'deskripsi_tp' => $tpDef['deskripsi_tp'],
                        'kode_ah' => $tpDef['kode_ah'],
                        'target_periode' => $tpDef['target_periode'],
                        'urutan' => $tpDef['urutan'],
                    ]);
                    $tpAdded++;
                }
            }

            $allTps = MapelPilihanTp::where('mapel_pilihan_id', $mapil->id)
                ->where('semester_id', $semester->id)
                ->orderBy('urutan')
                ->get();

            $anggotas = MapelPilihanAnggota::with('siswa')
                ->where('mapel_pilihan_id', $mapil->id)
                ->where('status', 'aktif')
                ->whereHas('siswa', fn ($q) => $q->where('status', 'aktif'))
                ->get();

            $studentsUpdated = 0;

            foreach ($anggotas as $anggota) {
                $siswaId = $anggota->siswa_id;
                $changed = false;

                $existingFormatifs = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswaId)
                    ->where('semester_id', $semester->id)
                    ->get()
                    ->keyBy('mapel_pilihan_tp_id');

                $existingNhs = NilaiMapelPilihanHarian::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswaId)
                    ->get()
                    ->keyBy('target_periode');

                $existingSum = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $mapil->id)
                    ->where('siswa_id', $siswaId)
                    ->where('semester_id', $semester->id)
                    ->first();

                // Pastikan komponen 9M1 bernilai minimal KKM; jika 9M1 sudah tinggi (>80),
                // komponen 9M2 yang masih kosong/<KKM dibatasi agar NA tetap di rentang 75-80.
                $tpScores = [];
                $tpsB1 = $allTps->filter(fn ($tp) => ($tp->target_periode === '9M1') || empty($tp->target_periode));
                foreach ($tpsB1->values() as $idx => $tp) {
                    $cur = $existingFormatifs->get($tp->id)?->nilai;
                    if ($cur === null || (float) $cur < $kkm) {
                        $maxB1 = $tpScores !== [] && max($tpScores) >= 82 ? 76 : 78;
                        $val = $this->deterministicRangeScore($kode, $siswaId, "tp{$tp->urutan}", 75, $maxB1);
                        $this->saveFormatifScore($mapil->id, $siswaId, $semester->id, $tp, $val, $idx === 0 ? 'AH 1' : 'AH 2');
                        $tpScores[$tp->id] = (float) $val;
                        $changed = true;
                    } else {
                        $tpScores[$tp->id] = (float) $cur;
                    }
                }

                $nh1Cur = $existingNhs->get('9M1')?->nilai;
                if ($nh1Cur === null || (float) $nh1Cur < $kkm) {
                    $nh1Val = (float) $this->deterministicRangeScore($kode, $siswaId, 'nh9m1', 76, 79);
                    NilaiMapelPilihanHarian::updateOrCreate(
                        ['siswa_id' => $siswaId, 'mapel_pilihan_id' => $mapil->id, 'target_periode' => '9M1'],
                        ['nilai' => $nh1Val]
                    );
                    $changed = true;
                } else {
                    $nh1Val = (float) $nh1Cur;
                }

                $stsCur = $existingSum?->sts_1;
                if ($stsCur === null || (float) $stsCur < $kkm) {
                    $stsVal = (float) $this->deterministicRangeScore($kode, $siswaId, 'sts1', 75, 79);
                    $changed = true;
                } else {
                    $stsVal = (float) $stsCur;
                }

                $b1TpVals = array_intersect_key($tpScores, array_flip($tpsB1->pluck('id')->all()));
                $rataB1 = ! empty($b1TpVals) ? array_sum($b1TpVals) / count($b1TpVals) : 77.0;
                $est9m1 = ($rataB1 * 0.4) + ($stsVal * 0.3) + ($nh1Val * 0.3);
                $b2Max = $est9m1 >= 83.5 ? 75 : ($est9m1 >= 81.0 ? 76 : 79);

                foreach ($allTps->where('target_periode', '9M2')->values() as $idx => $tp) {
                    $cur = $existingFormatifs->get($tp->id)?->nilai;
                    if ($cur === null || (float) $cur < $kkm) {
                        $val = $this->deterministicRangeScore($kode, $siswaId, "tp{$tp->urutan}", 75, $b2Max);
                        $this->saveFormatifScore($mapil->id, $siswaId, $semester->id, $tp, $val, $idx === 0 ? 'AH 3' : 'AH 4');
                        $changed = true;
                    }
                }

                $nh2Cur = $existingNhs->get('9M2')?->nilai;
                if ($nh2Cur === null || (float) $nh2Cur < $kkm) {
                    $nh2Val = (float) $this->deterministicRangeScore($kode, $siswaId, 'nh9m2', 75, $b2Max);
                    NilaiMapelPilihanHarian::updateOrCreate(
                        ['siswa_id' => $siswaId, 'mapel_pilihan_id' => $mapil->id, 'target_periode' => '9M2'],
                        ['nilai' => $nh2Val]
                    );
                    $changed = true;
                }

                $sasCur = $existingSum?->sas;
                if ($sasCur === null || (float) $sasCur < $kkm) {
                    $sasVal = (float) $this->deterministicRangeScore($kode, $siswaId, 'sas', 75, $b2Max);
                    $changed = true;
                } else {
                    $sasVal = (float) $sasCur;
                }

                if ($stsCur === null || (float) $stsCur < $kkm || $sasCur === null || (float) $sasCur < $kkm) {
                    NilaiMapelPilihanSumatif::updateOrCreate(
                        [
                            'mapel_pilihan_id' => $mapil->id,
                            'siswa_id' => $siswaId,
                            'semester_id' => $semester->id,
                        ],
                        [
                            'sts_1' => $stsVal,
                            'sas' => $sasVal,
                        ]
                    );
                }

                if ($changed) {
                    $studentsUpdated++;
                }
            }

            $this->calculateAndSaveRekap($mapil, $semester);

            $summary[$kode] = [
                'tp_added' => $tpAdded,
                'students_updated' => $studentsUpdated,
            ];
        }

        return $summary;
    }

    protected function saveFormatifScore(
        int $mapilId,
        int $siswaId,
        int $semesterId,
        MapelPilihanTp $tp,
        float $nilai,
        string $fallbackKodeAh
    ): void {
        NilaiMapelPilihanFormatif::updateOrCreate(
            [
                'mapel_pilihan_id' => $mapilId,
                'siswa_id' => $siswaId,
                'semester_id' => $semesterId,
                'mapel_pilihan_tp_id' => $tp->id,
            ],
            [
                'kode_ah' => $tp->kode_ah ?: $fallbackKodeAh,
                'nilai' => $nilai,
            ]
        );
    }

    /**
     * Menghasilkan skor deterministik pada rentang [$min, $max] per siswa & slot.
     */
    protected function deterministicRangeScore(string $kode, int $siswaId, string $slot, int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }

        $span = ($max - $min) + 1;
        $hash = (int) sprintf('%u', crc32("{$kode}:{$siswaId}:{$slot}"));

        return $min + ($hash % $span);
    }

    /**
     * Definisi TP 3 dan TP 4 (blok 9M2) untuk Mapel Pilihan tingkat XI yang baru memiliki 2 TP.
     */
    protected function xiExtraTpBlueprints(): array
    {
        return [
            'MEL-LN' => [
                [
                    'urutan' => 3,
                    'kode_tp' => 'TP 3',
                    'kode_ah' => 'AH 3',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Pemahaman Teks dan Percakapan Dasar',
                    'deskripsi_tp' => 'Murid mampu memahami informasi utama dari teks dan percakapan sederhana berbahasa Jerman dalam konteks kehidupan sehari-hari dan dunia kerja.',
                ],
                [
                    'urutan' => 4,
                    'kode_tp' => 'TP 4',
                    'kode_ah' => 'AH 4',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Komunikasi Lisan dan Budaya Kerja Ausbildung',
                    'deskripsi_tp' => 'Murid mampu mempraktikkan perkenalan diri, dialog keseharian sederhana dalam bahasa Jerman, serta mengenali etos dan budaya kerja program Ausbildung.',
                ],
            ],
            'BKR-PMN' => [
                [
                    'urutan' => 3,
                    'kode_tp' => 'TP 3',
                    'kode_ah' => 'AH 3',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Promosi Digital dan Komunikasi Penjualan',
                    'deskripsi_tp' => 'Murid mampu menyusun materi promosi pemasaran digital dan melakukan komunikasi penjualan secara efektif sesuai target pasar industri.',
                ],
                [
                    'urutan' => 4,
                    'kode_tp' => 'TP 4',
                    'kode_ah' => 'AH 4',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Evaluasi Proyek dan Etika Kerja Industri',
                    'deskripsi_tp' => 'Murid mampu mengevaluasi hasil pelaksanaan proyek pemasaran serta menunjukkan sikap kerja profesional dan kolaboratif sesuai standar industri.',
                ],
            ],
            'BKR-HTL' => [
                [
                    'urutan' => 3,
                    'kode_tp' => 'TP 3',
                    'kode_ah' => 'AH 3',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Grooming dan Komunikasi Perhotelan',
                    'deskripsi_tp' => 'Murid mampu menerapkan standar penampilan diri (grooming), etika komunikasi perhotelan, dan pelayanan prima sesuai standar industri HOREKA.',
                ],
                [
                    'urutan' => 4,
                    'kode_tp' => 'TP 4',
                    'kode_ah' => 'AH 4',
                    'target_periode' => '9M2',
                    'lingkup_materi' => 'Simulasi SOP Operasional HOREKA',
                    'deskripsi_tp' => 'Murid mampu mempraktikkan simulasi prosedur kerja dasar operasional perhotelan serta kesiapan budaya kerja industri HOREKA.',
                ],
            ],
        ];
    }
}
