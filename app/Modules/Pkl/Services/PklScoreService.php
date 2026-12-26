<?php

namespace App\Modules\Pkl\Services;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Services\PenilaianScoreCalculator;
use App\Modules\Pkl\Models\NilaiPklAkhir;
use App\Modules\Pkl\Models\NilaiPklSidang;
use App\Modules\Pkl\Models\NilaiPklTp;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Support\PklRubricDefinition;
use Illuminate\Support\Collection;

class PklScoreService
{
    public function __construct(
        protected PenilaianScoreCalculator $calculator
    ) {
    }

    public function ensureDefaultPeriode(Semester $semester): PklPeriode
    {
        $existing = PklPeriode::where('semester_id', $semester->id)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return PklPeriode::create([
            'semester_id' => $semester->id,
            'nama' => 'PKL Semester ' . ucfirst((string) $semester->semester) . ' ' . ($semester->tahunAjaran?->nama ?? ''),
            'bobot_dudi' => 60,
            'bobot_sidang' => 40,
            'kkm' => 75.00,
            'is_active' => true,
        ]);
    }

    /**
     * Isi 4 TP standar Kemendikdasmen per jurusan untuk semester (idempoten).
     */
    public function seedDefaultTps(Semester $semester, ?int $jurusanId = null): int
    {
        $jurusans = $jurusanId
            ? Jurusan::where('id', $jurusanId)->get()
            : Jurusan::where('is_active', true)->orderBy('id')->get();

        $created = 0;
        foreach ($jurusans as $jurusan) {
            foreach (PklRubricDefinition::defaultTpsForJurusan((string) $jurusan->kode) as $def) {
                $exists = PklTp::where('semester_id', $semester->id)
                    ->where('jurusan_id', $jurusan->id)
                    ->where('elemen', $def['elemen'])
                    ->exists();

                if (! $exists) {
                    PklTp::create([
                        'semester_id' => $semester->id,
                        'jurusan_id' => $jurusan->id,
                        'elemen' => $def['elemen'],
                        'kode' => $def['kode'],
                        'deskripsi' => $def['deskripsi'],
                        'urutan' => $def['urutan'],
                        'is_active' => true,
                    ]);
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * Hitung rata-rata 4 komponen Sidang PKL langsung dari 13 aspek skala 0-100.
     * Komponen parsial tetap menghitung rata-rata aspek terisi, sedangkan nilai_sidang
     * hanya final bila ke-13 aspek sudah lengkap.
     */
    public function calculateSidang(array $scores): array
    {
        $result = [];
        $componentScores = [];
        $allComplete = true;

        foreach (PklRubricDefinition::COMPONENTS as $comp) {
            $vals = [];
            foreach (array_keys($comp['aspects']) as $field) {
                $raw = $scores[$field] ?? null;
                if ($raw !== null && $raw !== '' && is_numeric($raw)) {
                    $num = (float) $raw;
                    if ($num >= 0 && $num <= 100) {
                        $vals[] = round($num, 2);
                    }
                }
            }

            if (! empty($vals)) {
                $avg = round(array_sum($vals) / count($vals), 2);
                $result[$comp['rata_field']] = $avg;
                $result[$comp['nilai_field']] = $avg;
                if (count($vals) === count($comp['aspects'])) {
                    $componentScores[] = $avg;
                } else {
                    $allComplete = false;
                }
            } else {
                $result[$comp['rata_field']] = null;
                $result[$comp['nilai_field']] = null;
                $allComplete = false;
            }
        }

        $result['nilai_sidang'] = ($allComplete && count($componentScores) === count(PklRubricDefinition::COMPONENTS))
            ? round(array_sum($componentScores) / count($componentScores), 2)
            : null;

        return $result;
    }

    public function formatTpDescription(PklTp $tp, ?float $skor, float $kkm = 75): string
    {
        if ($skor === null) {
            return '';
        }

        $focus = lcfirst(rtrim(trim((string) $tp->deskripsi), '.'));
        if ($skor >= 90) {
            return "Peserta didik menunjukkan penguasaan yang sangat baik dalam {$focus}.";
        }
        if ($skor >= 80) {
            return "Peserta didik menunjukkan penguasaan yang baik dalam {$focus}.";
        }
        if ($skor >= $kkm) {
            return "Peserta didik mampu {$focus} dengan cukup baik.";
        }

        return "Peserta didik perlu bimbingan lebih lanjut dalam {$focus}.";
    }

    public function recalculatePenempatan(PklPenempatan $penempatan): NilaiPklAkhir
    {
        $penempatan->load(['periode', 'nilaiTps.tp', 'nilaiSidang']);

        $periode = $penempatan->periode;
        $bobotDudi = $periode ? (int) $periode->bobot_dudi : 60;
        $bobotSidang = $periode ? (int) $periode->bobot_sidang : 40;
        $totalBobot = max(1, $bobotDudi + $bobotSidang);
        $kkm = $periode ? (float) $periode->kkm : 75.0;

        // Isi deskripsi otomatis untuk nilai TP yang sudah ada namun deskripsinya masih kosong
        $tpScores = [];
        foreach ($penempatan->nilaiTps as $nt) {
            if ($nt->skor === null || ! is_numeric($nt->skor)) {
                continue;
            }
            $score = (float) $nt->skor;
            if ($nt->tp && trim((string) $nt->deskripsi) === '') {
                $nt->deskripsi = $this->formatTpDescription($nt->tp, $score, $kkm);
                $nt->save();
            }
            $tpScores[] = [
                'skor' => $score,
                'tp' => $nt->tp,
            ];
        }

        $nilaiDudi = ! empty($tpScores)
            ? round(array_sum(array_column($tpScores, 'skor')) / count($tpScores), 2)
            : null;

        // Rekalkulasi Sidang bila record ada
        $nilaiSidang = null;
        if ($penempatan->nilaiSidang) {
            $sidang = $penempatan->nilaiSidang;
            $calc = $this->calculateSidang($sidang->toArray());
            $sidang->fill($calc)->save();
            $nilaiSidang = $calc['nilai_sidang'];
        }

        // Bobot gabungan ketat: jika dua bobot > 0, keduanya wajib terisi untuk Nilai Akhir final
        $nilaiAkhir = null;
        if ($bobotDudi > 0 && $bobotSidang > 0) {
            if ($nilaiDudi !== null && $nilaiSidang !== null) {
                $nilaiAkhir = round((($nilaiDudi * $bobotDudi) + ($nilaiSidang * $bobotSidang)) / $totalBobot, 2);
            }
        } elseif ($bobotDudi > 0 && $nilaiDudi !== null) {
            $nilaiAkhir = $nilaiDudi;
        } elseif ($bobotSidang > 0 && $nilaiSidang !== null) {
            $nilaiAkhir = $nilaiSidang;
        }

        $settings = PengaturanPenilaian::getActive();
        $predikat = $this->calculator->resolvePredikat($nilaiAkhir, $kkm, $settings);
        $status = $nilaiAkhir === null
            ? 'belum_lengkap'
            : ($nilaiAkhir >= $kkm ? 'kompeten' : 'belum_kompeten');

        [$descTinggi, $descRendah] = $this->buildRaporNarratives($tpScores, $kkm);

        $existing = NilaiPklAkhir::where('pkl_penempatan_id', $penempatan->id)->first();

        return NilaiPklAkhir::updateOrCreate(
            ['pkl_penempatan_id' => $penempatan->id],
            [
                'siswa_id' => $penempatan->siswa_id,
                'semester_id' => $penempatan->semester_id,
                'nilai_dudi' => $nilaiDudi,
                'nilai_sidang' => $nilaiSidang,
                'nilai_akhir' => $nilaiAkhir,
                'predikat' => $predikat,
                'status' => $status,
                'deskripsi_tertinggi' => $descTinggi,
                'deskripsi_terendah' => $descRendah,
                'deskripsi_manual' => $existing?->deskripsi_manual,
            ]
        );
    }

    /**
     * @param  array<int, array{skor: float, tp: ?PklTp}>  $tpScores
     * @return array{0: string, 1: string}
     */
    private function buildRaporNarratives(array $tpScores, float $kkm): array
    {
        $valid = array_values(array_filter($tpScores, fn ($item) => $item['tp'] !== null));
        if (empty($valid)) {
            return ['', ''];
        }

        usort($valid, fn ($a, $b) => $b['skor'] <=> $a['skor']);
        $highest = $valid[0];
        $lowest = $valid[count($valid) - 1];

        $highText = lcfirst(rtrim(trim((string) $highest['tp']->deskripsi), '.'));
        $descTinggi = $highest['skor'] >= 85
            ? "Menunjukkan penguasaan yang sangat baik dalam {$highText}."
            : ($highest['skor'] >= $kkm
                ? "Menunjukkan penguasaan yang baik dalam {$highText}."
                : "Mulai menunjukkan pemahaman dalam {$highText}.");

        $descRendah = '';
        if (count($valid) > 1 && ($lowest['tp']->id !== $highest['tp']->id) && ($lowest['skor'] < $highest['skor'] || $lowest['skor'] < $kkm)) {
            $lowText = lcfirst(rtrim(trim((string) $lowest['tp']->deskripsi), '.'));
            $descRendah = $lowest['skor'] < $kkm
                ? "Perlu bimbingan dalam {$lowText}."
                : "Perlu peningkatan dan penguatan dalam {$lowText}.";
        } elseif ($lowest['skor'] < $kkm) {
            $lowText = lcfirst(rtrim(trim((string) $lowest['tp']->deskripsi), '.'));
            $descRendah = "Perlu bimbingan dalam {$lowText}.";
        }

        return [$descTinggi, $descRendah];
    }

    public function getStudentPklPlacements(int $siswaId, int $semesterId, ?Collection $preloaded = null): Collection
    {
        if ($preloaded !== null) {
            return $preloaded->values();
        }

        return PklPenempatan::with(['periode', 'dudi', 'pembimbing', 'nilaiTps.tp', 'nilaiSidang', 'nilaiAkhir'])
            ->where('siswa_id', $siswaId)
            ->where('semester_id', $semesterId)
            ->orderBy('tanggal_mulai')
            ->orderBy('id')
            ->get();
    }

    /**
     * Format baris Praktik Kerja Lapangan untuk Rapor Pemerintah (pola MapelPilihanScoreService).
     */
    public function getStudentRecordForPemerintah(Siswa $siswa, Semester $semester, ?Collection $preloadedPenempatans = null): ?object
    {
        $placements = $this->getStudentPklPlacements($siswa->id, $semester->id, $preloadedPenempatans);
        $tingkat = strtoupper((string) ($siswa->rombel?->tingkat ?? ''));
        $isXiiGanjil = $tingkat === 'XII' && str_contains(strtolower((string) $semester->semester), 'ganjil');

        if ($placements->isEmpty() && ! $isXiiGanjil) {
            return null;
        }

        $firstPeriode = $placements->first()?->periode;
        $kkm = $firstPeriode ? (float) $firstPeriode->kkm : 75.0;

        $finalScores = [];
        $descTinggi = '';
        $descRendah = '';
        $descManual = null;
        $bestScore = null;
        $worstScore = null;

        foreach ($placements as $p) {
            $na = $p->nilaiAkhir;
            if (! $na) {
                continue;
            }
            if ($na->nilai_akhir !== null) {
                $val = (float) $na->nilai_akhir;
                $finalScores[] = $val;
                if ($bestScore === null || $val >= $bestScore) {
                    $bestScore = $val;
                    $descTinggi = (string) ($na->deskripsi_tertinggi ?: $descTinggi);
                }
                if ($worstScore === null || $val <= $worstScore) {
                    $worstScore = $val;
                    $descRendah = (string) ($na->deskripsi_terendah ?: $descRendah);
                }
            } else {
                $descTinggi = $descTinggi ?: (string) ($na->deskripsi_tertinggi ?? '');
                $descRendah = $descRendah ?: (string) ($na->deskripsi_terendah ?? '');
            }
            if ($descManual === null && trim((string) $na->deskripsi_manual) !== '') {
                $descManual = (string) $na->deskripsi_manual;
            }
        }

        $avgScore = ! empty($finalScores) ? round(array_sum($finalScores) / count($finalScores), 2) : null;
        $settings = PengaturanPenilaian::getActive();
        $predikat = $this->calculator->resolvePredikat($avgScore, $kkm, $settings);
        $status = $avgScore === null
            ? 'belum_lengkap'
            : ($avgScore >= $kkm ? 'kompeten' : 'belum_kompeten');

        return (object) [
            'is_seni' => false,
            'is_mapil' => false,
            'is_pkl' => true,
            'mapel' => new Mapel([
                'kode' => 'PKL',
                'nama' => 'Praktik Kerja Lapangan',
                'kkm_default' => $kkm,
                'urutan' => 950,
            ]),
            'mapel_nama' => 'Praktik Kerja Lapangan',
            'kkm' => $kkm,
            'status' => $status,
            'kelompok' => null,
            'kelompok_kode' => 'B',
            'kelompok_nama' => 'Muatan Kejuruan',
            'kelompok_urutan' => 2,
            'mapel_urutan' => 950,
            'nilai_akhir' => $avgScore,
            'predikat' => $predikat,
            'deskripsi_tertinggi' => $descTinggi,
            'deskripsi_terendah' => $descRendah,
            'deskripsi_manual' => $descManual,
        ];
    }
}
