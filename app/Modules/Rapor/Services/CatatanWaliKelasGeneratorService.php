<?php

namespace App\Modules\Rapor\Services;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Sistem\Models\PeriodeRapor;
use Illuminate\Support\Collection;

class CatatanWaliKelasGeneratorService
{
    private const COMPOUND_FIRST_NAMES = [
        'muhammad', 'muhamad', 'mohammad', 'mohamad', 'mochamad', 'mochammad',
        'nur', 'siti', 'sri', 'putri', 'raden',
    ];

    private const EKSKUL_RANKS = [
        'sangat baik' => 5,
        'baik sekali' => 4,
        'baik' => 3,
        'cukup baik' => 2,
        'cukup' => 1,
        'kurang baik' => 0,
        'sangat kurang' => -1,
    ];

    /**
     * Analisis data rapor siswa menjadi ringkasan terstruktur (array skalar aman untuk Livewire).
     */
    public function analyze(
        Siswa $siswa,
        Collection $records,
        array $rekapAbsen,
        Collection $ekskuls,
        Collection $prestasis,
        Semester $semester,
        ?PeriodeRapor $periode = null,
    ): array {
        $panggilan = $this->formatNamaPanggilan((string) ($siswa->nama ?? ''));

        $competent = [];
        $belowKkm = [];
        $incomplete = [];
        $numericScores = [];

        foreach ($records as $r) {
            $nama = trim((string) ($r->mapel_nama ?? ($r->mapel?->nama ?? '')));
            if ($nama === '') {
                continue;
            }
            $short = $this->shortMapelName($nama);
            $nilai = isset($r->nilai_akhir) && $r->nilai_akhir !== null ? (float) $r->nilai_akhir : null;
            $kkm = isset($r->kkm) && $r->kkm !== null ? (float) $r->kkm : 75.0;
            $status = (string) ($r->status ?? '');

            if ($nilai !== null) {
                $numericScores[] = $nilai;
            }

            $isBelowKkm = $status === 'belum_kompeten' || ($nilai !== null && $nilai < $kkm);
            $isIncomplete = ! $isBelowKkm && ($status === 'belum_lengkap' || $nilai === null);

            $entry = [
                'nama' => $nama,
                'short' => $short,
                'nilai' => $nilai,
                'kkm' => $kkm,
            ];

            if ($isBelowKkm) {
                $belowKkm[] = $entry;
            } elseif ($isIncomplete) {
                $incomplete[] = $entry;
            } else {
                $competent[] = $entry;
            }
        }

        usort($competent, fn ($a, $b) => ($b['nilai'] <=> $a['nilai']) ?: strcmp($a['nama'], $b['nama']));
        usort($belowKkm, fn ($a, $b) => (($a['nilai'] ?? -1) <=> ($b['nilai'] ?? -1)) ?: strcmp($a['nama'], $b['nama']));
        usort($incomplete, fn ($a, $b) => strcmp($a['nama'], $b['nama']));

        $totalMapel = count($competent) + count($belowKkm) + count($incomplete);
        $tuntasCount = count($competent);
        $belowCount = count($belowKkm);
        $incompleteCount = count($incomplete);
        $rataRata = ! empty($numericScores) ? round(array_sum($numericScores) / count($numericScores), 1) : null;

        $topMapels = $this->uniqueShorts($competent, 2);
        $focusMapels = $this->uniqueShorts($belowKkm, 2);
        $incompleteMapels = $this->uniqueShorts($incomplete, 2);

        if ($totalMapel === 0 || ($tuntasCount === 0 && $belowCount === 0 && $incompleteCount > 0)) {
            $tier = 'no_data';
        } elseif ($incompleteCount >= (int) ceil($totalMapel * 0.4) && ($tuntasCount > 0 || $belowCount > 0)) {
            $tier = 'mostly_incomplete';
        } elseif ($belowCount === 0 && $incompleteCount === 0 && $rataRata !== null && $rataRata >= 82.0) {
            $tier = 'unggul';
        } elseif ($belowCount === 0 && $incompleteCount === 0 && $rataRata !== null) {
            $tier = 'baik_tuntas';
        } elseif ($belowCount === 0 && $incompleteCount > 0 && $tuntasCount > 0) {
            $tier = 'baik_ada_tanggungan';
        } elseif ($belowCount >= 1 && $belowCount <= 2 && $tuntasCount >= $belowCount) {
            $tier = 'cukup_perlu_penguatan';
        } else {
            $tier = 'perlu_pendampingan';
        }

        // Absensi
        $sakit = max(0, (int) ($rekapAbsen['sakit'] ?? 0));
        $izin = max(0, (int) ($rekapAbsen['izin'] ?? 0));
        $alpa = max(0, (int) ($rekapAbsen['alpa'] ?? 0));

        if ($sakit === 0 && $izin === 0 && $alpa === 0) {
            $absenTier = 'sempurna';
        } elseif ($alpa === 0 && $sakit <= 3) {
            $absenTier = 'nihil_alpa_sehat';
        } elseif ($alpa === 0 && $sakit >= 4) {
            $absenTier = 'nihil_alpa_banyak_sakit';
        } elseif ($alpa >= 1 && $alpa <= 2) {
            $absenTier = 'alpa_ringan';
        } else {
            $absenTier = 'alpa_tinggi';
        }

        // Ekstrakurikuler
        $scoredEkskuls = [];
        foreach ($ekskuls as $e) {
            $rawName = trim((string) ($e->ekstrakurikuler?->nama ?? ($e->nama ?? '')));
            if ($rawName === '') {
                continue;
            }
            $isWajib = (bool) ($e->ekstrakurikuler?->is_wajib ?? false) || stripos($rawName, 'wajib') !== false;
            $cleanName = $this->cleanEkskulName($rawName);

            $predRaw = trim((string) ($e->nilai_huruf ?? ''));
            $predKey = strtolower($predRaw);
            $rank = self::EKSKUL_RANKS[$predKey] ?? null;
            if ($rank === null && isset($e->nilai_angka) && $e->nilai_angka !== null) {
                $num = (float) $e->nilai_angka;
                if ($num >= 90) {
                    $rank = 5;
                    $predRaw = 'Sangat Baik';
                } elseif ($num >= 85) {
                    $rank = 4;
                    $predRaw = 'Baik Sekali';
                } elseif ($num >= 78) {
                    $rank = 3;
                    $predRaw = 'Baik';
                } elseif ($num >= 70) {
                    $rank = 2;
                    $predRaw = 'Cukup Baik';
                } elseif ($num >= 60) {
                    $rank = 1;
                    $predRaw = 'Cukup';
                } else {
                    $rank = 0;
                    $predRaw = 'Kurang Baik';
                }
            }

            if ($rank === null) {
                continue;
            }

            $scoredEkskuls[] = [
                'nama' => $cleanName,
                'predikat' => $predRaw,
                'rank' => $rank,
                'is_wajib' => $isWajib,
            ];
        }

        usort($scoredEkskuls, function ($a, $b) {
            if ($b['rank'] !== $a['rank']) {
                return $b['rank'] <=> $a['rank'];
            }
            // Utamakan ekskul pilihan (UPD) bila sama-sama >= Baik Sekali
            if ($a['rank'] >= 4 && $a['is_wajib'] !== $b['is_wajib']) {
                return $a['is_wajib'] <=> $b['is_wajib'];
            }
            return strcmp($a['nama'], $b['nama']);
        });

        $bestEkskulRow = $scoredEkskuls[0] ?? null;
        if (! $bestEkskulRow) {
            $ekskulTier = 'kosong';
            $bestEkskul = null;
            $bestEkskulPredikat = null;
        } elseif ($bestEkskulRow['rank'] >= 4) {
            $ekskulTier = 'unggul';
            $bestEkskul = $bestEkskulRow['nama'];
            $bestEkskulPredikat = $bestEkskulRow['predikat'];
        } elseif ($bestEkskulRow['rank'] === 3) {
            $ekskulTier = 'baik';
            $bestEkskul = $bestEkskulRow['nama'];
            $bestEkskulPredikat = $bestEkskulRow['predikat'];
        } elseif ($bestEkskulRow['rank'] >= 1) {
            $ekskulTier = 'cukup';
            $bestEkskul = $bestEkskulRow['nama'];
            $bestEkskulPredikat = $bestEkskulRow['predikat'];
        } else {
            // Jangan memuji ekskul Kurang Baik / Sangat Kurang
            $ekskulTier = 'kurang';
            $bestEkskul = null;
            $bestEkskulPredikat = null;
        }

        // Prestasi
        $prestasiCount = $prestasis->count();
        $topPrestasi = null;
        if ($prestasiCount > 0) {
            $p = $prestasis->first();
            $topPrestasi = [
                'nama_prestasi' => trim((string) ($p->nama_prestasi ?? '')),
                'peringkat' => trim((string) ($p->peringkat ?? '')),
                'tingkat_label' => trim((string) ($p->tingkat_label ?? '')),
            ];
        }

        $isGenap = str_contains(strtolower((string) ($semester->semester ?? '')), 'genap');
        $waktuIni = $periode ? 'periode ' . ($periode->sebutan ?: $periode->nama) : 'semester ini';
        $waktuDepan = $periode ? 'periode berikutnya' : ($isGenap ? 'jenjang berikutnya' : 'semester berikutnya');

        return [
            'panggilan' => $panggilan,
            'tier' => $tier,
            'rata_rata' => $rataRata,
            'total_mapel' => $totalMapel,
            'tuntas_count' => $tuntasCount,
            'belum_tuntas_count' => $belowCount,
            'belum_lengkap_count' => $incompleteCount,
            'top_mapels' => $topMapels,
            'focus_mapels' => $focusMapels,
            'incomplete_mapels' => $incompleteMapels,
            'sakit' => $sakit,
            'izin' => $izin,
            'alpa' => $alpa,
            'absen_tier' => $absenTier,
            'ekskul_tier' => $ekskulTier,
            'best_ekskul' => $bestEkskul,
            'best_ekskul_predikat' => $bestEkskulPredikat,
            'prestasi_count' => $prestasiCount,
            'top_prestasi' => $topPrestasi,
            'waktu_ini' => $waktuIni,
            'waktu_depan' => $waktuDepan,
        ];
    }

    /**
     * Hasilkan narasi catatan personal, deterministik, 2–3 kalimat (~40–65 kata).
     * CATATAN PENTING: Tidak boleh mengandung frasa "Wali Kelas".
     */
    public function generate(
        Siswa $siswa,
        Collection $records,
        array $rekapAbsen,
        Collection $ekskuls,
        Collection $prestasis,
        Semester $semester,
        ?PeriodeRapor $periode = null,
        int $variationOffset = 0,
    ): string {
        $info = $this->analyze($siswa, $records, $rekapAbsen, $ekskuls, $prestasis, $semester, $periode);
        $seed = sprintf('%u', crc32($siswa->id . '|' . $semester->id . '|' . ($periode?->id ?? 'sem') . '|' . $variationOffset));

        $nama = 'Ananda ' . $info['panggilan'];
        $waktuIni = $info['waktu_ini'];
        $waktuDepan = $info['waktu_depan'];
        $topList = $this->joinList($info['top_mapels']);
        $focusList = $this->joinList($info['focus_mapels']);
        $incompleteList = $this->joinList($info['incomplete_mapels']);

        // --- Kalimat 1: Pembuka Akademik + Mapel Unggulan ---
        $s1 = $this->buildSentence1($info, $nama, $waktuIni, $topList, $seed);

        // --- Kalimat 2 & 3: Fokus perbaikan atau sorotan positif + jangkar karakter + penutup ---
        $hasAcademicAction = $info['belum_tuntas_count'] > 0 || $info['belum_lengkap_count'] > 0;
        $hasPrestasi = ! empty($info['top_prestasi']['nama_prestasi']);
        $hasGoodEkskul = in_array($info['ekskul_tier'], ['unggul', 'baik'], true) && ! empty($info['best_ekskul']);
        $absenTier = $info['absen_tier'];

        $s2 = '';
        $s3 = '';
        $absenMentioned = false;

        if ($info['tier'] === 'no_data') {
            $s2 = $this->buildNoDataMiddle($info, $waktuIni, $seed);
            $s3 = $this->buildPositiveClosing($waktuDepan, $seed, 'no_data');
        } elseif ($hasAcademicAction) {
            // Kalimat 2: Arahan konstruktif spesifik (mapel belum tuntas / belum lengkap)
            $s2 = $this->buildFocusSentence($info, $focusList, $incompleteList, $seed, $absenMentioned);

            // Kalimat 3: Jangkar positif (prestasi / ekskul / kehadiran) + penutup semangat
            $s3 = $this->buildAnchorAndClosing($info, $waktuDepan, $hasPrestasi, $hasGoodEkskul, $absenMentioned, $seed);
        } else {
            // Semua tuntas: Kalimat 2 soroti prestasi/ekskul/kehadiran
            $s2 = $this->buildSpotlightSentence($info, $hasPrestasi, $hasGoodEkskul, $absenMentioned, $seed);

            // Kalimat 3: Catatan ringan kehadiran (jika alpa belum disebut) + penutup
            if (! $absenMentioned && in_array($absenTier, ['alpa_ringan', 'alpa_tinggi'], true)) {
                $s3 = $this->buildAttendanceReminderClosing($info, $waktuDepan, $seed);
            } elseif (! $absenMentioned && $absenTier === 'nihil_alpa_banyak_sakit') {
                $s3 = $this->buildHealthReminderClosing($info, $waktuDepan, $seed);
            } else {
                $s3 = $this->buildPositiveClosing($waktuDepan, $seed, 'tuntas');
            }
        }

        $text = implode(' ', array_filter([$s1, $s2, $s3], fn ($part) => trim($part) !== ''));
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        $text = preg_replace('/\.{2,}/', '.', $text) ?? $text;
        $text = preg_replace('/\s+([.,;!?])/', '$1', $text) ?? $text;
        $text = trim($text);

        if ($text !== '' && ! preg_match('/[.!?]$/', $text)) {
            $text .= '.';
        }

        return $text;
    }

    /**
     * Kembalikan catatan manual jika ada; jika kosong, hasilkan otomatis.
     */
    public function resolveCatatan(
        string $savedCatatan,
        Siswa $siswa,
        Collection $records,
        array $rekapAbsen,
        Collection $ekskuls,
        Collection $prestasis,
        Semester $semester,
        ?PeriodeRapor $periode = null,
        int $variationOffset = 0,
    ): string {
        $clean = trim($savedCatatan);
        if ($clean !== '') {
            return $clean;
        }

        return $this->generate($siswa, $records, $rekapAbsen, $ekskuls, $prestasis, $semester, $periode, $variationOffset);
    }

    /**
     * Fallback untuk Blade PDF ketika dipanggil langsung tanpa catatan tersimpan.
     */
    public function generateFromStudentData(array $data, int $variationOffset = 0): string
    {
        $siswa = $data['siswa'] ?? null;
        $semester = $data['semester'] ?? null;
        if (! $siswa instanceof Siswa || ! $semester instanceof Semester) {
            return 'Terus tingkatkan semangat belajar, kedisiplinan, dan keaktifan dalam setiap kegiatan sekolah.';
        }

        $grouped = $data['groupedAcademic'] ?? collect();
        $records = collect();
        if ($grouped instanceof Collection) {
            foreach ($grouped as $group) {
                if ($group instanceof Collection) {
                    $records = $records->concat($group);
                } elseif (is_array($group)) {
                    $records = $records->concat($group);
                } else {
                    $records->push($group);
                }
            }
        }

        $rekapAbsen = is_array($data['rekapAbsen'] ?? null) ? $data['rekapAbsen'] : [];
        $ekskuls = ($data['ekskuls'] ?? null) instanceof Collection ? $data['ekskuls'] : collect($data['ekskuls'] ?? []);
        $prestasis = ($data['prestasis'] ?? null) instanceof Collection ? $data['prestasis'] : collect($data['prestasis'] ?? []);
        $periode = ($data['periode'] ?? null) instanceof PeriodeRapor ? $data['periode'] : null;

        return $this->generate($siswa, $records, $rekapAbsen, $ekskuls, $prestasis, $semester, $periode, $variationOffset);
    }

    public function formatNamaPanggilan(string $nama): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $nama) ?? '');
        if ($clean === '') {
            return 'Siswa';
        }

        $tokens = explode(' ', $clean);
        $first = $tokens[0];
        $firstStripped = rtrim($first, '.');
        $firstLower = strtolower($firstStripped);

        $isAbbreviation = str_ends_with($first, '.') || mb_strlen($firstStripped) <= 2 || in_array($firstLower, ['muh', 'moh', 'moch', 'ach', 'abd'], true);
        if ($isAbbreviation && isset($tokens[1])) {
            return $this->toTitleWord($tokens[1]);
        }

        if (in_array($firstLower, self::COMPOUND_FIRST_NAMES, true) && isset($tokens[1])) {
            return $this->toTitleWord($tokens[0]) . ' ' . $this->toTitleWord($tokens[1]);
        }

        return $this->toTitleWord($first);
    }

    public function shortMapelName(string $nama): string
    {
        $n = trim(preg_replace('/\s+/', ' ', $nama) ?? '');
        $lower = strtolower($n);

        if ($lower === 'pendidikan agama islam dan budi pekerti') {
            return 'PAI';
        }
        if (str_contains($lower, 'praktik kerja lapangan')) {
            return 'PKL';
        }
        if (str_contains($lower, 'jasmani') && str_contains($lower, 'olahraga')) {
            return 'PJOK';
        }
        if (str_contains($lower, 'projek ilmu pengetahuan alam dan sosial')) {
            return 'IPAS';
        }
        if (str_contains($lower, 'koding dan kecerdasan artifisial')) {
            return 'Koding & KA';
        }
        if (str_contains($lower, 'projek kreatif dan kewirausahaan')) {
            return 'PKK';
        }
        if (preg_match('/^seni budaya\s*:\s*(.+)$/i', $n, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/^seni budaya\s*\(\s*([^)]+)\s*\)$/i', $n, $m)) {
            return trim($m[1]);
        }
        if (str_contains($lower, 'pengembangan perangkat lunak dan gim')) {
            return str_contains($lower, 'konsentrasi') ? 'Konsentrasi PPLG' : 'Dasar Keahlian PPLG';
        }
        if (str_contains($lower, 'teknik jaringan komputer dan telekomunikasi')) {
            return str_contains($lower, 'konsentrasi') ? 'Konsentrasi TJKT' : 'Dasar Keahlian TJKT';
        }
        if (preg_match('/^dasar program keahlian\s+(.+)$/i', $n, $m)) {
            return 'Dasar Keahlian ' . trim($m[1]);
        }
        if (preg_match('/^konsentrasi keahlian\s+(.+)$/i', $n, $m)) {
            return 'Konsentrasi ' . trim($m[1]);
        }

        return $n;
    }

    private function buildSentence1(array $info, string $nama, string $waktuIni, string $topList, string $seed): string
    {
        switch ($info['tier']) {
            case 'unggul':
                $withTop = [
                    "{$nama} menunjukkan capaian belajar yang sangat memuaskan pada {$waktuIni}, terutama pada {$topList}.",
                    "Prestasi belajar {$nama} selama {$waktuIni} sangat membanggakan dengan keunggulan menonjol di {$topList}.",
                    "{$nama} berhasil menuntaskan seluruh mata pelajaran dengan hasil gemilang pada {$waktuIni}, paling menonjol pada {$topList}.",
                    "Selama {$waktuIni}, {$nama} tampil konsisten dan berprestasi tinggi, khususnya pada {$topList}.",
                    "Capaian akademik {$nama} pada {$waktuIni} patut diapresiasi, dengan penguasaan sangat baik di {$topList}.",
                ];
                $noTop = [
                    "{$nama} menunjukkan capaian belajar yang sangat memuaskan dan tuntas pada seluruh mata pelajaran {$waktuIni}.",
                    "Prestasi belajar {$nama} selama {$waktuIni} sangat membanggakan dengan ketuntasan penuh di semua mata pelajaran.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_unggul') : $this->pick($noTop, $seed, 's1_unggul_nt');

            case 'baik_tuntas':
                $withTop = [
                    "{$nama} menuntaskan seluruh mata pelajaran dengan baik pada {$waktuIni}, dengan hasil paling kuat di {$topList}.",
                    "Perkembangan belajar {$nama} selama {$waktuIni} berjalan positif dan tuntas, terutama pada {$topList}.",
                    "{$nama} menunjukkan usaha belajar yang stabil pada {$waktuIni} dan menonjol di {$topList}.",
                    "Selama {$waktuIni}, {$nama} berhasil menyelesaikan semua capaian kompetensi dengan baik, khususnya pada {$topList}.",
                    "Hasil belajar {$nama} pada {$waktuIni} sudah baik dan merata, dengan keunggulan pada {$topList}.",
                ];
                $noTop = [
                    "{$nama} berhasil menuntaskan seluruh mata pelajaran dengan baik pada {$waktuIni}.",
                    "Perkembangan belajar {$nama} selama {$waktuIni} menunjukkan hasil positif dan tuntas.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_baik') : $this->pick($noTop, $seed, 's1_baik_nt');

            case 'baik_ada_tanggungan':
                $withTop = [
                    "{$nama} mencatat capaian yang baik pada {$waktuIni}, terutama pada {$topList}.",
                    "Selama {$waktuIni}, {$nama} sudah menguasai banyak materi dengan baik, menonjol di {$topList}.",
                    "Perkembangan akademik {$nama} pada {$waktuIni} cukup menggembirakan, khususnya pada {$topList}.",
                    "{$nama} menunjukkan potensi belajar yang baik di {$waktuIni}, paling tampak pada {$topList}.",
                    "Capaian {$nama} pada mata pelajaran yang telah dinilai sudah baik, terutama di {$topList}.",
                ];
                $noTop = [
                    "{$nama} menunjukkan perkembangan belajar yang baik pada sebagian besar mata pelajaran {$waktuIni}.",
                    "Selama {$waktuIni}, {$nama} mampu mengikuti pembelajaran dengan cukup baik.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_bt') : $this->pick($noTop, $seed, 's1_bt_nt');

            case 'cukup_perlu_penguatan':
                $withTop = [
                    "{$nama} menunjukkan perkembangan yang cukup baik pada {$waktuIni}, dengan nilai menonjol di {$topList}.",
                    "Selama {$waktuIni}, {$nama} telah menguasai sebagian besar pelajaran dengan baik, terutama {$topList}.",
                    "{$nama} memiliki potensi positif pada {$waktuIni}, terlihat jelas dari capaiannya di {$topList}.",
                    "Usaha belajar {$nama} selama {$waktuIni} patut dihargai, khususnya pada {$topList}.",
                    "Capaian belajar {$nama} pada {$waktuIni} cukup stabil, paling baik di {$topList}.",
                ];
                $noTop = [
                    "{$nama} menunjukkan usaha belajar yang cukup baik selama {$waktuIni}.",
                    "Perkembangan belajar {$nama} pada {$waktuIni} sudah berjalan, namun masih perlu pemantapan.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_cukup') : $this->pick($noTop, $seed, 's1_cukup_nt');

            case 'perlu_pendampingan':
                $withTop = [
                    "{$nama} masih memiliki potensi besar untuk berkembang lebih optimal pada {$waktuIni}, seperti terlihat di {$topList}.",
                    "Meski menghadapi beberapa tantangan akademik pada {$waktuIni}, {$nama} tetap menunjukkan hasil baik di {$topList}.",
                    "{$nama} perlu pendampingan belajar lebih terarah pada {$waktuIni}, dengan modal positif pada {$topList}.",
                    "Selama {$waktuIni}, {$nama} sudah memperlihatkan kemampuan yang menjanjikan pada {$topList}.",
                    "{$nama} membutuhkan dorongan dan rutinitas belajar yang lebih konsisten, berbekal capaian baiknya di {$topList}.",
                ];
                $noTop = [
                    "{$nama} memerlukan pendampingan dan motivasi belajar lebih intensif pada {$waktuIni}.",
                    "Selama {$waktuIni}, {$nama} masih perlu membangun ritme belajar yang lebih konsisten dan terarah.",
                    "{$nama} memiliki ruang besar untuk meningkatkan capaian belajarnya melalui pendampingan yang lebih dekat.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_damping') : $this->pick($noTop, $seed, 's1_damping_nt');

            case 'mostly_incomplete':
                $withTop = [
                    "Pada {$waktuIni}, {$nama} sudah menunjukkan capaian baik di {$topList}, namun beberapa nilai belum lengkap.",
                    "{$nama} memiliki hasil positif pada {$topList} di {$waktuIni}, meski sebagian penilaian masih tertunda.",
                    "Selama {$waktuIni}, potensi {$nama} terlihat di {$topList}, tetapi kelengkapan evaluasi belajar perlu segera dituntaskan.",
                    "Capaian {$nama} pada {$topList} cukup baik, namun masih ada beberapa mata pelajaran {$waktuIni} yang belum lengkap.",
                ];
                $noTop = [
                    "Pada {$waktuIni}, sebagian besar penilaian belajar {$nama} masih belum lengkap.",
                    "Kelengkapan data dan tugas belajar {$nama} pada {$waktuIni} perlu segera dipenuhi.",
                    "Selama {$waktuIni}, beberapa evaluasi belajar {$nama} belum tuntas tercatat.",
                ];
                return $topList !== '' ? $this->pick($withTop, $seed, 's1_inc') : $this->pick($noTop, $seed, 's1_inc_nt');

            default: // no_data
                return $this->pick([
                    "{$nama} diharapkan terus menjaga semangat dan kesiapan mengikuti seluruh rangkaian belajar pada {$waktuIni}.",
                    "Pada {$waktuIni}, {$nama} didorong untuk tetap aktif berpartisipasi dalam setiap kegiatan pembelajaran di sekolah.",
                    "{$nama} perlu terus membangun kebiasaan belajar yang tertib dan bertanggung jawab selama {$waktuIni}.",
                    "Semoga {$nama} senantiasa bersemangat mengembangkan potensi diri sepanjang {$waktuIni}.",
                ], $seed, 's1_nodata');
        }
    }

    private function buildFocusSentence(array $info, string $focusList, string $incompleteList, string $seed, bool &$absenMentioned): string
    {
        $parts = [];
        if ($focusList !== '' && $incompleteList !== '') {
            $parts[] = $this->pick([
                "Fokuskan penguatan pada {$focusList}, sekaligus segera lengkapi penilaian {$incompleteList} bersama guru pengampu.",
                "Perlu pendalaman lebih lanjut di {$focusList} serta penyelesaian tanggungan nilai pada {$incompleteList}.",
                "Dianjurkan mengulang materi {$focusList} secara rutin dan menuntaskan evaluasi {$incompleteList} tepat waktu.",
                "Tingkatkan pemahaman pada {$focusList} dan komunikasikan kelengkapan tugas {$incompleteList} agar hasil makin optimal.",
            ], $seed, 's2_both');
        } elseif ($focusList !== '') {
            $parts[] = $this->pick([
                "Berikan perhatian lebih pada {$focusList} melalui latihan rutin dan diskusi dengan guru pengampu.",
                "Tingkatkan kembali penguasaan materi di {$focusList} agar ketuntasan belajar semakin merata.",
                "Dianjurkan mengulang pokok bahasan {$focusList} secara bertahap supaya hasilnya lebih baik.",
                "Perkuat pemahaman pada {$focusList} dengan manajemen waktu belajar yang lebih teratur di rumah.",
                "Jangan ragu berkonsultasi mengenai kesulitan di {$focusList} agar capaian segera mencapai KKM.",
            ], $seed, 's2_focus');
        } elseif ($incompleteList !== '') {
            $parts[] = $this->pick([
                "Segera koordinasikan penyelesaian tugas dan penilaian pada {$incompleteList} agar seluruh rapor lengkap.",
                "Mohon tuntaskan kelengkapan nilai {$incompleteList} bersama guru terkait dalam waktu dekat.",
                "Lengkapi administrasi penilaian {$incompleteList} agar hasil belajar tercatat menyeluruh.",
                "Pastikan seluruh komponen evaluasi pada {$incompleteList} segera dipenuhi tanpa tertunda.",
            ], $seed, 's2_inc');
        }

        $tail = '';
        if ($info['absen_tier'] === 'alpa_tinggi') {
            $absenMentioned = true;
            $tail = $this->pick([
                " Selain itu, perbaiki kehadiran karena tercatat {$info['alpa']} hari tanpa keterangan.",
                " Kehadiran juga perlu ditingkatkan mengingat adanya {$info['alpa']} hari tanpa keterangan.",
            ], $seed, 's2_alpa_hi');
        } elseif ($info['absen_tier'] === 'alpa_ringan') {
            $absenMentioned = true;
            $tail = $this->pick([
                " Jaga juga konsistensi kehadiran agar tidak muncul catatan alpa ({$info['alpa']} hari).",
                " Perhatikan pula disiplin masuk sekolah karena terdapat {$info['alpa']} hari tanpa keterangan.",
            ], $seed, 's2_alpa_lo');
        } elseif ($info['absen_tier'] === 'nihil_alpa_banyak_sakit') {
            $absenMentioned = true;
            $tail = $this->pick([
                " Tetap jaga kesehatan ya, mengingat tercatat {$info['sakit']} hari izin sakit meski tanpa alpa.",
                " Semoga kondisi kesehatan selalu prima setelah sempat izin sakit {$info['sakit']} hari.",
            ], $seed, 's2_sakit');
        }

        return ($parts[0] ?? '') . $tail;
    }

    private function buildSpotlightSentence(array $info, bool $hasPrestasi, bool $hasGoodEkskul, bool &$absenMentioned, string $seed): string
    {
        $chunks = [];

        if ($hasPrestasi) {
            $p = $info['top_prestasi'];
            $label = $p['nama_prestasi'];
            if ($p['peringkat'] !== '') {
                $label .= ' (' . $p['peringkat'] . ($p['tingkat_label'] !== '' ? ' tingkat ' . $p['tingkat_label'] : '') . ')';
            }
            $chunks[] = $this->pick([
                "Apresiasi khusus atas prestasi {$label}",
                "Capaian itu semakin membanggakan dengan prestasi {$label}",
                "Kiprah positif turut ditunjukkan lewat prestasi {$label}",
            ], $seed, 's2_prestasi');
        }

        if ($hasGoodEkskul) {
            $ek = $info['best_ekskul'];
            $pred = strtolower((string) $info['best_ekskul_predikat']);
            if (! empty($chunks)) {
                $chunks[] = $this->pick([
                    "serta keaktifan {$pred} di {$ek}",
                    "dan partisipasi yang {$pred} pada kegiatan {$ek}",
                ], $seed, 's2_ek_join');
            } else {
                $chunks[] = $this->pick([
                    "Keaktifan di ekstrakurikuler {$ek} dengan predikat {$pred} turut mendukung pembentukan karakter",
                    "Partisipasi yang {$pred} dalam kegiatan {$ek} juga patut diapresiasi",
                    "Sikap aktif di {$ek} (predikat {$pred}) menjadi nilai tambah yang positif",
                    "Keterlibatan dalam {$ek} dengan hasil {$pred} menunjukkan keseimbangan akademik dan minat bakat",
                ], $seed, 's2_ek_only');
            }
        }

        $absenNote = '';
        if ($info['absen_tier'] === 'sempurna') {
            $absenMentioned = true;
            $absenNote = ! empty($chunks)
                ? ', didukung kehadiran penuh tanpa absen.'
                : $this->pick([
                    'Kedisiplinan kehadiran penuh tanpa absen menjadi teladan yang sangat baik.',
                    'Catatan kehadiran sempurna sepanjang waktu belajar patut dipertahankan.',
                ], $seed, 's2_abs_perf');
        } elseif ($info['absen_tier'] === 'nihil_alpa_sehat') {
            $absenMentioned = true;
            $absenNote = ! empty($chunks)
                ? ', serta kedisiplinan hadir tanpa alpa.'
                : $this->pick([
                    'Kedisiplinan yang baik tanpa catatan alpa turut menunjang keberhasilan belajar.',
                    'Kehadiran tertib tanpa keterangan alpa menjadi kebiasaan positif yang perlu dijaga.',
                ], $seed, 's2_abs_good');
        } elseif (! empty($chunks)) {
            $absenNote = '.';
        }

        if (empty($chunks)) {
            return $absenNote !== '' ? $absenNote : $this->pick([
                'Sikap belajar yang teratur dan rasa tanggung jawabnya terus menunjukkan perkembangan positif.',
                'Konsistensi dalam mengikuti pembelajaran menjadi modal berharga untuk melangkah lebih jauh.',
            ], $seed, 's2_plain');
        }

        return implode(' ', $chunks) . $absenNote;
    }

    private function buildAnchorAndClosing(array $info, string $waktuDepan, bool $hasPrestasi, bool $hasGoodEkskul, bool $absenMentioned, string $seed): string
    {
        if ($hasPrestasi) {
            $p = $info['top_prestasi'];
            $label = $p['nama_prestasi'] . ($p['peringkat'] !== '' ? " ({$p['peringkat']})" : '');
            return $this->pick([
                "Prestasi {$label} membuktikan potensimu; terus semangat melangkah lebih baik pada {$waktuDepan}.",
                "Jadikan pencapaian {$label} sebagai penyemangat untuk meraih hasil lebih optimal di {$waktuDepan}.",
            ], $seed, 's3_pres');
        }

        if ($hasGoodEkskul) {
            $ek = $info['best_ekskul'];
            $pred = strtolower((string) $info['best_ekskul_predikat']);
            return $this->pick([
                "Pertahankan keaktifan {$pred} di {$ek} dan terus tingkatkan prestasi pada {$waktuDepan}.",
                "Nilai positif di {$ek} ({$pred}) menjadi modal baik untuk bangkit lebih kuat pada {$waktuDepan}.",
                "Seimbangkan keaktifan {$ek} yang sudah {$pred} dengan target belajar lebih baik di {$waktuDepan}.",
            ], $seed, 's3_ek');
        }

        if (! $absenMentioned && $info['absen_tier'] === 'sempurna') {
            return $this->pick([
                "Kehadiran penuh tanpa absen sudah sangat baik; terus semangat memperbaiki hasil pada {$waktuDepan}.",
                "Modal disiplin hadir penuh akan sangat membantu meraih capaian lebih tinggi di {$waktuDepan}.",
            ], $seed, 's3_perf');
        }

        if (! $absenMentioned && $info['absen_tier'] === 'nihil_alpa_sehat') {
            return $this->pick([
                "Disiplin tanpa alpa adalah modal berharga; tetap optimis dan tekun menghadapi {$waktuDepan}.",
                "Pertahankan kehadiran tanpa alpa dan bangun kebiasaan belajar konsisten untuk {$waktuDepan}.",
            ], $seed, 's3_noalpa');
        }

        return $this->pick([
            "Tetap optimis dan percaya diri dalam memperbaiki capaian pada {$waktuDepan}.",
            "Dengan ketekunan dan dukungan keluarga, hasil belajar di {$waktuDepan} pasti semakin meningkat.",
            "Terus jaga motivasi dan kerja keras untuk meraih hasil terbaik pada {$waktuDepan}.",
            "Langkah kecil yang konsisten akan membawa perubahan besar pada {$waktuDepan}.",
        ], $seed, 's3_gen');
    }

    private function buildNoDataMiddle(array $info, string $waktuIni, string $seed): string
    {
        if ($info['absen_tier'] === 'alpa_tinggi') {
            return "Catatan kehadiran {$waktuIni} menunjukkan {$info['alpa']} hari tanpa keterangan sehingga kedisiplinan perlu segera diperbaiki.";
        }
        if ($info['absen_tier'] === 'alpa_ringan') {
            return "Perhatikan kembali disiplin kehadiran karena tercatat {$info['alpa']} hari tanpa keterangan pada {$waktuIni}.";
        }
        if ($info['absen_tier'] === 'nihil_alpa_banyak_sakit') {
            return "Meski tercatat {$info['sakit']} hari sakit tanpa alpa, semoga kesehatan selalu terjaga agar dapat mengikuti belajar dengan optimal.";
        }
        if ($info['absen_tier'] === 'sempurna') {
            return $this->pick([
                'Kehadiran penuh tanpa absen menjadi teladan kedisiplinan yang sangat baik.',
                'Catatan kehadiran sempurna sepanjang waktu belajar patut dipertahankan.',
            ], $seed, 's2_nd_perf');
        }
        if (in_array($info['ekskul_tier'], ['unggul', 'baik'], true) && $info['best_ekskul']) {
            return "Keaktifan pada kegiatan {$info['best_ekskul']} dengan predikat " . strtolower((string) $info['best_ekskul_predikat']) . ' patut diapresiasi.';
        }

        return $this->pick([
            'Segera koordinasikan kelengkapan evaluasi belajar dengan guru pengampu terkait.',
            'Jaga komunikasi aktif dengan guru agar setiap perkembangan belajar tercatat dengan baik.',
        ], $seed, 's2_nd_plain');
    }

    private function buildAttendanceReminderClosing(array $info, string $waktuDepan, string $seed): string
    {
        return $this->pick([
            "Tingkatkan disiplin kehadiran karena tercatat {$info['alpa']} hari tanpa keterangan agar prestasi {$waktuDepan} kian gemilang.",
            "Perbaiki pula kehadiran ({$info['alpa']} hari alpa) supaya hasil belajar pada {$waktuDepan} semakin maksimal.",
        ], $seed, 's3_alpa');
    }

    private function buildHealthReminderClosing(array $info, string $waktuDepan, string $seed): string
    {
        return $this->pick([
            "Tetap jaga kesehatan setelah izin sakit {$info['sakit']} hari agar semakin siap menjalani {$waktuDepan}.",
            "Semoga kondisi tubuh senantiasa bugar (tercatat {$info['sakit']} hari sakit) untuk meraih hasil terbaik pada {$waktuDepan}.",
        ], $seed, 's3_sakit');
    }

    private function buildPositiveClosing(string $waktuDepan, string $seed, string $slot): string
    {
        return $this->pick([
            "Pertahankan semangat dan terus kembangkan potensi diri pada {$waktuDepan}.",
            "Terus rendah hati, tekun, dan menjadi teladan positif pada {$waktuDepan}.",
            "Semoga prestasi dan karakter baik ini terus berlanjut di {$waktuDepan}.",
            "Pertahankan ritme belajar positif ini untuk meraih cita-cita lebih tinggi pada {$waktuDepan}.",
            "Bangga atas usaha kerasmu; tetap bersinar dan produktif pada {$waktuDepan}.",
        ], $seed, "s3_pos_{$slot}");
    }

    private function pick(array $pool, string $seed, string $slot): string
    {
        if (empty($pool)) {
            return '';
        }
        $idx = ((int) sprintf('%u', crc32($seed . ':' . $slot))) % count($pool);
        return $pool[$idx];
    }

    private function uniqueShorts(array $entries, int $limit): array
    {
        $out = [];
        foreach ($entries as $e) {
            if (! in_array($e['short'], $out, true)) {
                $out[] = $e['short'];
            }
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    private function joinList(array $items): string
    {
        $items = array_values(array_filter(array_map('trim', $items)));
        if (empty($items)) {
            return '';
        }
        if (count($items) === 1) {
            return $items[0];
        }
        return $items[0] . ' dan ' . $items[1];
    }

    private function cleanEkskulName(string $nama): string
    {
        $clean = preg_replace('/\s*\(\s*wajib\s*\)\s*/i', '', $nama) ?? $nama;
        return trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    }

    private function toTitleWord(string $word): string
    {
        return mb_convert_case(mb_strtolower(trim($word, " \t\n\r\0\x0B.")), MB_CASE_TITLE, 'UTF-8');
    }
}
