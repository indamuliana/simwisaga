<?php

namespace App\Modules\Ekstrakurikuler\Services;

use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\SeniBudaya\Services\SeniBudayaService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class UpdSenbudMasterImportService
{
    public function __construct(
        protected EkstrakurikulerService $ekskulService,
        protected SeniBudayaService $seniBudayaService
    ) {}

    /**
     * Alias nama UPD -> nama kanonik di master ekstrakurikulers
     */
    public static function updAliasMap(): array
    {
        return [
            'pramuka' => ['nama' => 'Pramuka (Wajib)', 'is_wajib' => true],
            'pramuka (wajib)' => ['nama' => 'Pramuka (Wajib)', 'is_wajib' => true],
            'badminton' => ['nama' => 'Badminton', 'is_wajib' => false],
            'bulutangkis' => ['nama' => 'Badminton', 'is_wajib' => false],
            'basket' => ['nama' => 'Basket', 'is_wajib' => false],
            'bola basket' => ['nama' => 'Basket', 'is_wajib' => false],
            'futsal' => ['nama' => 'Futsal', 'is_wajib' => false],
            'futsal club' => ['nama' => 'Futsal', 'is_wajib' => false],
            'hadroh' => ['nama' => 'Hadroh', 'is_wajib' => false],
            'literasi & bahasa jepang' => ['nama' => 'Literasi & Bahasa Jepang', 'is_wajib' => false],
            'literasi dan bahasa jepang' => ['nama' => 'Literasi & Bahasa Jepang', 'is_wajib' => false],
            'pmr' => ['nama' => 'PMR', 'is_wajib' => false],
            'palang merah remaja (pmr)' => ['nama' => 'PMR', 'is_wajib' => false],
            'palang merah remaja' => ['nama' => 'PMR', 'is_wajib' => false],
            'panahan' => ['nama' => 'Panahan', 'is_wajib' => false],
            'paskibra' => ['nama' => 'Paskibra', 'is_wajib' => false],
            'silat' => ['nama' => 'Silat', 'is_wajib' => false],
            'pencak silat' => ['nama' => 'Silat', 'is_wajib' => false],
            'taekwondo' => ['nama' => 'Taekwondo', 'is_wajib' => false],
            'tunas hijau' => ['nama' => 'Tunas Hijau', 'is_wajib' => false],
            'voli' => ['nama' => 'Voli', 'is_wajib' => false],
            'bola voli' => ['nama' => 'Voli', 'is_wajib' => false],
        ];
    }

    /**
     * Alias nama Seni Budaya -> kode & nama kanonik
     */
    public static function senbudAliasMap(): array
    {
        return [
            'paduan suara' => ['kode' => 'PADUS', 'nama' => 'Paduan Suara'],
            'seni musik' => ['kode' => 'MUSIK', 'nama' => 'Seni Musik'],
            'musik modern' => ['kode' => 'MUSIK', 'nama' => 'Seni Musik'],
            'musik' => ['kode' => 'MUSIK', 'nama' => 'Seni Musik'],
            'seni rupa' => ['kode' => 'RUPA', 'nama' => 'Seni Rupa'],
            'rupa' => ['kode' => 'RUPA', 'nama' => 'Seni Rupa'],
            'seni tari' => ['kode' => 'TARI', 'nama' => 'Seni Tari'],
            'tari tradisional' => ['kode' => 'TARI', 'nama' => 'Seni Tari'],
            'tari' => ['kode' => 'TARI', 'nama' => 'Seni Tari'],
            'teater' => ['kode' => 'TEATER', 'nama' => 'Teater'],
        ];
    }

    /**
     * Alias nama Mapel Pilihan -> kode, nama kanonik, dan tingkat
     */
    public static function mapilAliasMap(): array
    {
        return [
            'koding dan kecerdasan artifisial' => [
                'kode' => 'KKA',
                'nama' => 'Koding dan Kecerdasan Artifisial',
                'tingkats' => ['X'],
            ],
            'kka' => [
                'kode' => 'KKA',
                'nama' => 'Koding dan Kecerdasan Artifisial',
                'tingkats' => ['X'],
            ],
            'kelas melanjutkan dalam negeri' => [
                'kode' => 'MEL-DN',
                'nama' => 'Kelas Melanjutkan Dalam Negeri',
                'tingkats' => ['XI'],
            ],
            'melanjutkan dalam negeri' => [
                'kode' => 'MEL-DN',
                'nama' => 'Kelas Melanjutkan Dalam Negeri',
                'tingkats' => ['XI'],
            ],
            'mel-dn' => [
                'kode' => 'MEL-DN',
                'nama' => 'Kelas Melanjutkan Dalam Negeri',
                'tingkats' => ['XI'],
            ],
            'kelas melanjutkan luar negeri (ausbildung)' => [
                'kode' => 'MEL-LN',
                'nama' => 'Kelas Melanjutkan Luar Negeri (Ausbildung)',
                'tingkats' => ['XI'],
            ],
            'melanjutkan luar negeri' => [
                'kode' => 'MEL-LN',
                'nama' => 'Kelas Melanjutkan Luar Negeri (Ausbildung)',
                'tingkats' => ['XI'],
            ],
            'mel-ln' => [
                'kode' => 'MEL-LN',
                'nama' => 'Kelas Melanjutkan Luar Negeri (Ausbildung)',
                'tingkats' => ['XI'],
            ],
            'kelas bekerja pplg' => [
                'kode' => 'BKR-PPLG',
                'nama' => 'Kelas Bekerja PPLG',
                'tingkats' => ['XI'],
            ],
            'kelas bekerja pemasaran' => [
                'kode' => 'BKR-PMN',
                'nama' => 'Kelas Bekerja Pemasaran',
                'tingkats' => ['XI'],
            ],
            'kelas bekerja perhotelan' => [
                'kode' => 'BKR-HTL',
                'nama' => 'Kelas Bekerja Perhotelan',
                'tingkats' => ['XI'],
            ],
        ];
    }

    public function normalizeUpdName(?string $raw): ?array
    {
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return null;
        }

        $key = strtolower($clean);
        $map = self::updAliasMap();
        if (isset($map[$key])) {
            return $map[$key];
        }

        return ['nama' => $clean, 'is_wajib' => false];
    }

    public function normalizeSenbudName(?string $raw): ?array
    {
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return null;
        }

        $key = strtolower($clean);
        $map = self::senbudAliasMap();
        if (isset($map[$key])) {
            return $map[$key];
        }

        $kode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $clean), 0, 12)) ?: 'SENBUD';

        return ['kode' => $kode, 'nama' => $clean];
    }

    public function normalizeMapilName(?string $raw, ?string $studentTingkat = null): ?array
    {
        $clean = $this->cleanText($raw);
        if ($clean === '') {
            return null;
        }

        $key = strtolower($clean);
        $map = self::mapilAliasMap();
        if (isset($map[$key])) {
            return $map[$key];
        }

        $kode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $clean), 0, 15)) ?: 'MAPIL';
        $tingkat = $studentTingkat ?: (str_contains($key, 'koding') ? 'X' : 'XI');

        return ['kode' => $kode, 'nama' => $clean, 'tingkats' => [$tingkat]];
    }

    /**
     * Parse nilai STS / SAS (menerima 7 predikat teks ATAU angka 0..100)
     */
    public function parseScoreOrPredikat(?string $raw): array
    {
        $clean = $this->cleanText($raw);
        if ($clean === '' || $clean === '-') {
            return ['present' => false, 'valid' => true, 'predikat' => null, 'numeric' => null, 'is_manual' => false];
        }

        if (is_numeric($clean)) {
            $num = min(100.0, max(0.0, (float) $clean));
            $pred = $this->ekskulService->resolvePredikatFromScore($num);

            return [
                'present' => true,
                'valid' => true,
                'predikat' => $pred,
                'numeric' => round($num, 2),
                'is_manual' => false,
            ];
        }

        $norm = EkstrakurikulerService::normalizePredikat($clean);
        if ($norm !== null) {
            return [
                'present' => true,
                'valid' => true,
                'predikat' => $norm,
                'numeric' => null,
                'is_manual' => true,
            ];
        }

        return [
            'present' => true,
            'valid' => false,
            'predikat' => null,
            'numeric' => null,
            'is_manual' => false,
            'raw' => $clean,
        ];
    }

    /**
     * Membaca CSV atau Excel dan menghasilkan preview tervalidasi lengkap sebelum commit
     */
    public function parseAndPreview(string $filePath, int $semesterId, array $options = []): array
    {
        $rawRows = $this->loadTabularRows($filePath);
        [$headerIdx, $colMap] = $this->detectHeaderColumns($rawRows);

        if ($headerIdx === null || !isset($colMap['nama'])) {
            throw new \InvalidArgumentException('Format header file tidak dikenali. Pastikan terdapat kolom NIS, NAMA, UPD 1, NAMA SENBUD, atau MAPEL PILIHAN.');
        }

        $allActiveStudents = Siswa::with('rombel')
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
            ->get();

        $allStudents = Siswa::with('rombel')->get();
        $byNipd = $allStudents->filter(fn($s) => trim((string) $s->nipd) !== '')->keyBy(fn($s) => trim((string) $s->nipd));
        $byNisn = $allStudents->filter(fn($s) => trim((string) $s->nisn) !== '')->keyBy(fn($s) => trim((string) $s->nisn));
        $byNama = $allStudents->keyBy(fn($s) => strtolower($this->cleanText($s->nama)));

        $existingUpdNames = Ekstrakurikuler::pluck('nama')->map(fn($n) => strtolower(trim($n)))->flip()->all();
        $existingSenbudNames = SeniBudaya::pluck('nama')->map(fn($n) => strtolower(trim($n)))->flip()->all();
        $existingMapilNames = MapelPilihan::pluck('nama')->map(fn($n) => strtolower(trim($n)))->flip()->all();

        $rows = [];
        $seenSiswaIds = [];
        $matchedStudents = 0;
        $errorCount = 0;
        $warningCount = 0;
        $updEntries = 0;
        $stsCount = 0;
        $sasCount = 0;
        $senbudEntries = 0;
        $mapilEntries = 0;

        $newUpdMasters = [];
        $newSenbudMasters = [];
        $newMapilMasters = [];

        $totalRaw = count($rawRows);
        for ($i = $headerIdx + 1; $i < $totalRaw; $i++) {
            $r = $rawRows[$i];
            $nis = $this->cellAt($r, $colMap['nis'] ?? null);
            $nama = $this->cellAt($r, $colMap['nama'] ?? null);
            $upd1Raw = $this->cellAt($r, $colMap['upd_1'] ?? null);
            $n1StsRaw = $this->cellAt($r, $colMap['nilai_1_sts'] ?? null);
            $n1SasRaw = $this->cellAt($r, $colMap['nilai_1_sas'] ?? null);
            $upd2Raw = $this->cellAt($r, $colMap['upd_2'] ?? null);
            $n2StsRaw = $this->cellAt($r, $colMap['nilai_2_sts'] ?? null);
            $n2SasRaw = $this->cellAt($r, $colMap['nilai_2_sas'] ?? null);
            $senbudRaw = $this->cellAt($r, $colMap['senbud'] ?? null);
            $mapilRaw = $this->cellAt($r, $colMap['mapil'] ?? null);

            // Lewati baris pemisah kosong (mis. ",,,,,,,,,,")
            if ($nis === '' && $nama === '' && $upd1Raw === '' && $upd2Raw === '' && $senbudRaw === '' && $mapilRaw === '') {
                continue;
            }

            $rowErrors = [];
            $rowWarnings = [];

            // Cari siswa (prioritas NIPD/NIS -> NISN -> Nama)
            $siswa = null;
            if ($nis !== '') {
                $siswa = $byNipd->get($nis) ?? $byNisn->get($nis);
            }
            if (!$siswa && $nama !== '') {
                $siswa = $byNama->get(strtolower($nama));
            }

            if (!$siswa) {
                $rowErrors[] = "Siswa tidak ditemukan di database (NIS: '{$nis}', Nama: '{$nama}').";
            } elseif (isset($seenSiswaIds[$siswa->id])) {
                $rowErrors[] = "Siswa duplikat di dalam file (baris sebelumnya sudah memuat NIS {$siswa->nipd}).";
            }

            if ($siswa && empty($rowErrors)) {
                $seenSiswaIds[$siswa->id] = true;
                $matchedStudents++;
            }

            // Parse UPD 1 & UPD 2
            $updSlots = [];
            $slotConfigs = [
                1 => ['upd' => $upd1Raw, 'sts' => $n1StsRaw, 'sas' => $n1SasRaw],
                2 => ['upd' => $upd2Raw, 'sts' => $n2StsRaw, 'sas' => $n2SasRaw],
            ];

            $seenUpdNamesInRow = [];
            foreach ($slotConfigs as $slotNo => $slot) {
                $updMeta = $this->normalizeUpdName($slot['upd']);
                $stsParsed = $this->parseScoreOrPredikat($slot['sts']);
                $sasParsed = $this->parseScoreOrPredikat($slot['sas']);

                if ($updMeta === null) {
                    if ($stsParsed['present'] || $sasParsed['present']) {
                        $rowWarnings[] = "Nilai UPD {$slotNo} terisi tetapi nama UPD {$slotNo} kosong.";
                    }
                    continue;
                }

                $canonName = $updMeta['nama'];
                $canonKey = strtolower($canonName);
                if (isset($seenUpdNamesInRow[$canonKey])) {
                    $rowWarnings[] = "UPD {$slotNo} ({$canonName}) duplikat dengan UPD 1 pada siswa yang sama.";
                    continue;
                }
                $seenUpdNamesInRow[$canonKey] = true;

                if (!$stsParsed['valid']) {
                    $rowErrors[] = "Predikat/nilai STS UPD {$slotNo} tidak valid: '{$stsParsed['raw']}'.";
                }
                if (!$sasParsed['valid']) {
                    $rowErrors[] = "Predikat/nilai SAS UPD {$slotNo} tidak valid: '{$sasParsed['raw']}'.";
                }

                if ($stsParsed['present'] && $stsParsed['valid']) {
                    $stsCount++;
                }
                if ($sasParsed['present'] && $sasParsed['valid']) {
                    $sasCount++;
                }

                if (!isset($existingUpdNames[$canonKey])) {
                    $newUpdMasters[$canonName] = $updMeta;
                }

                $updEntries++;
                $updSlots[] = [
                    'slot' => $slotNo,
                    'raw_nama' => $slot['upd'],
                    'nama' => $canonName,
                    'is_wajib' => (bool) ($updMeta['is_wajib'] ?? false),
                    'sts' => $stsParsed,
                    'sas' => $sasParsed,
                ];
            }

            // Parse Seni Budaya
            $senbudMeta = $this->normalizeSenbudName($senbudRaw);
            if ($senbudMeta !== null) {
                $senbudEntries++;
                if (!isset($existingSenbudNames[strtolower($senbudMeta['nama'])])) {
                    $newSenbudMasters[$senbudMeta['nama']] = $senbudMeta;
                }
            }

            // Parse Mapel Pilihan
            $tingkat = $siswa?->rombel?->tingkat;
            $mapilMeta = $this->normalizeMapilName($mapilRaw, $tingkat);
            if ($mapilMeta !== null) {
                $mapilEntries++;
                if (!isset($existingMapilNames[strtolower($mapilMeta['nama'])])) {
                    $newMapilMasters[$mapilMeta['nama']] = $mapilMeta;
                }
            }

            $isValid = empty($rowErrors);
            if (!$isValid) {
                $errorCount++;
            }
            if (!empty($rowWarnings)) {
                $warningCount++;
            }

            $rows[] = [
                'row_num' => $i + 1,
                'nis' => $nis,
                'nama_file' => $nama,
                'siswa_id' => $siswa?->id,
                'nama_db' => $siswa?->nama ?? '-',
                'rombel' => $siswa?->rombel?->nama ?? '-',
                'tingkat' => $tingkat,
                'upd_slots' => $updSlots,
                'senbud' => $senbudMeta,
                'mapil' => $mapilMeta,
                'is_valid' => $isValid,
                'errors' => $rowErrors,
                'warnings' => $rowWarnings,
            ];
        }

        // Identifikasi siswa aktif X/XI di DB yang belum tercantum di file
        $missingActiveXXI = [];
        foreach ($allActiveStudents as $act) {
            $t = $act->rombel?->tingkat;
            if (in_array($t, ['X', 'XI'], true) && !isset($seenSiswaIds[$act->id])) {
                $missingActiveXXI[] = [
                    'id' => $act->id,
                    'nipd' => $act->nipd,
                    'nama' => $act->nama,
                    'rombel' => $act->rombel?->nama ?? '-',
                    'tingkat' => $t,
                ];
            }
        }

        return [
            'semester_id' => $semesterId,
            'summary' => [
                'total_rows' => count($rows),
                'matched_students' => $matchedStudents,
                'error_count' => $errorCount,
                'warning_count' => $warningCount,
                'upd_entries' => $updEntries,
                'sts_count' => $stsCount,
                'sas_count' => $sasCount,
                'senbud_entries' => $senbudEntries,
                'mapil_entries' => $mapilEntries,
                'new_upd_masters' => array_keys($newUpdMasters),
                'new_senbud_masters' => array_keys($newSenbudMasters),
                'new_mapil_masters' => array_keys($newMapilMasters),
                'missing_active_x_xi_count' => count($missingActiveXXI),
            ],
            'rows' => $rows,
            'missing_active_x_xi' => $missingActiveXXI,
        ];
    }

    /**
     * Membersihkan data dummy awal (English Club, Rohis, Mapil Test X, serta keanggotaan dummy X HTL 1
     * di UPD/Senbud) tanpa menyentuh nilai akademik reguler, absensi, catatan wali kelas, maupun nilai KKA.
     */
    public function cleanDummyData(int $tahunAjaranId): array
    {
        $semesterIds = Semester::where('tahun_ajaran_id', $tahunAjaranId)->pluck('id')->all();

        $deletedUpdAnggota = 0;
        $deletedSbAnggota = 0;
        if (!empty($semesterIds)) {
            $deletedUpdAnggota = EkstrakurikulerAnggota::whereIn('semester_id', $semesterIds)->delete();
            $deletedSbAnggota = SeniBudayaAnggota::whereIn('semester_id', $semesterIds)->delete();
        }

        // Hapus master UPD dummy yang tidak ada di data sekolah
        $deletedUpdMaster = Ekstrakurikuler::whereIn('nama', ['English Club', 'Rohis & Seni Baca Quran'])->delete();

        // Selaraskan nama master UPD lama agar tidak duplikat
        $renameUpd = [
            'Palang Merah Remaja (PMR)' => 'PMR',
            'Futsal Club' => 'Futsal',
        ];
        foreach ($renameUpd as $oldName => $newName) {
            $old = Ekstrakurikuler::where('nama', $oldName)->first();
            $existingNew = Ekstrakurikuler::where('nama', $newName)->first();
            if ($old && !$existingNew) {
                $old->update(['nama' => $newName]);
            } elseif ($old && $existingNew) {
                $old->delete();
            }
        }

        // Standarisasi bobot & threshold pada seluruh master UPD
        Ekstrakurikuler::query()->update([
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'threshold_a' => 90,
            'threshold_b' => 80,
            'threshold_c' => 70,
        ]);

        // Selaraskan nama cabang Seni Budaya eksisting (pertahankan ID & TP-nya)
        $tari = SeniBudaya::where('kode', 'TARI')->orWhere('nama', 'Tari Tradisional')->first();
        if ($tari) {
            $tari->update(['kode' => 'TARI', 'nama' => 'Seni Tari', 'is_active' => true]);
        }
        $musik = SeniBudaya::where('kode', 'MUSIK')->orWhere('nama', 'Musik Modern')->first();
        if ($musik) {
            $musik->update(['kode' => 'MUSIK', 'nama' => 'Seni Musik', 'is_active' => true]);
        }

        // Hapus master Mapil dummy 'TEST' beserta keanggotaan & nilainya (cascade)
        $deletedMapilDummy = MapelPilihan::where('kode', 'TEST')
            ->orWhere('nama', 'Mapil Test X')
            ->delete();

        // Rapikan nama Mapil eksisting agar seragam dengan CSV
        $melDn = MapelPilihan::where('kode', 'MEL-DN')->first();
        if ($melDn) {
            $melDn->update(['nama' => 'Kelas Melanjutkan Dalam Negeri', 'tingkats' => ['XI']]);
            // Bersihkan anggota dummy kelas non-XI (mis. X HTL 1) yang nyasar di MEL-DN
            $strayIds = MapelPilihanAnggota::where('mapel_pilihan_id', $melDn->id)
                ->whereHas('siswa.rombel', fn($q) => $q->where('tingkat', '!=', 'XI'))
                ->pluck('siswa_id')
                ->all();
            if (!empty($strayIds)) {
                MapelPilihanAnggota::where('mapel_pilihan_id', $melDn->id)
                    ->whereIn('siswa_id', $strayIds)
                    ->delete();
                DB::table('nilai_mapil_akhirs')->where('mapel_pilihan_id', $melDn->id)->whereIn('siswa_id', $strayIds)->delete();
                DB::table('nilai_mapil_sumatifs')->where('mapel_pilihan_id', $melDn->id)->whereIn('siswa_id', $strayIds)->delete();
                DB::table('nilai_mapil_formatifs')->where('mapel_pilihan_id', $melDn->id)->whereIn('siswa_id', $strayIds)->delete();
            }
        }

        $melLn = MapelPilihan::where('kode', 'MEL-LN')->first();
        if ($melLn) {
            $melLn->update(['nama' => 'Kelas Melanjutkan Luar Negeri (Ausbildung)', 'tingkats' => ['XI']]);
        }

        return [
            'deleted_upd_anggota' => $deletedUpdAnggota,
            'deleted_sb_anggota' => $deletedSbAnggota,
            'deleted_upd_master' => $deletedUpdMaster,
            'deleted_mapil_dummy' => $deletedMapilDummy,
        ];
    }

    /**
     * Eksekusi sinkronisasi transaksional & idempoten ke database
     */
    public function commitImport(array $previewData, int $semesterId, array $options = []): array
    {
        $syncUpd = $options['sync_upd'] ?? true;
        $syncSenbud = $options['sync_senbud'] ?? true;
        $syncMapil = $options['sync_mapil'] ?? true;
        $autoPramuka = $options['auto_enroll_pramuka'] ?? true;
        $replaceChoices = $options['replace_student_choices'] ?? false;
        $cleanDummy = $options['clean_dummy'] ?? false;

        $semester = Semester::findOrFail($semesterId);
        $tahunAjaranId = $semester->tahun_ajaran_id;

        return DB::transaction(function () use (
            $previewData,
            $semesterId,
            $tahunAjaranId,
            $syncUpd,
            $syncSenbud,
            $syncMapil,
            $autoPramuka,
            $replaceChoices,
            $cleanDummy
        ) {
            $cleanReport = null;
            if ($cleanDummy && $tahunAjaranId) {
                $cleanReport = $this->cleanDummyData($tahunAjaranId);
            }

            $updModels = [];
            $senbudModels = [];
            $mapilModels = [];

            $stats = [
                'students_processed' => 0,
                'upd_memberships_synced' => 0,
                'upd_sts_saved' => 0,
                'upd_sas_saved' => 0,
                'senbud_synced' => 0,
                'mapil_synced' => 0,
                'pramuka_enrolled' => 0,
                'cleaned' => $cleanReport,
            ];

            if ($syncUpd || $autoPramuka) {
                $this->ensurePramukaMaster();
            }

            foreach ($previewData['rows'] ?? [] as $row) {
                if (empty($row['is_valid']) || empty($row['siswa_id'])) {
                    continue;
                }

                $siswaId = (int) $row['siswa_id'];
                $stats['students_processed']++;

                // 1. Sinkronisasi UPD Pilihan (maks. 2 per siswa)
                if ($syncUpd) {
                    $targetUpdIds = [];
                    $slots = array_slice($row['upd_slots'] ?? [], 0, EkstrakurikulerService::MAX_CHOICE_UPDS);

                    foreach ($slots as $slot) {
                        $updName = $slot['nama'];
                        if (!isset($updModels[$updName])) {
                            $updModels[$updName] = $this->findOrCreateUpdMaster($updName, (bool) ($slot['is_wajib'] ?? false));
                        }
                        $ekskul = $updModels[$updName];
                        $targetUpdIds[] = $ekskul->id;

                        $anggota = EkstrakurikulerAnggota::firstOrCreate(
                            [
                                'ekstrakurikuler_id' => $ekskul->id,
                                'siswa_id' => $siswaId,
                                'semester_id' => $semesterId,
                            ],
                            [
                                'status_keanggotaan' => 'aktif',
                                'nilai_presensi' => 100.00,
                                'persentase_kehadiran' => 100.00,
                            ]
                        );

                        $evaluations = $anggota->evaluations ?? [];
                        $updatePayload = ['status_keanggotaan' => 'aktif'];
                        $presensi = (float) ($anggota->nilai_presensi ?? 100.0);

                        // Nilai STS 1
                        if (!empty($slot['sts']['present']) && !empty($slot['sts']['valid'])) {
                            $stsEval = $this->buildSlotEval($slot['sts'], $ekskul, $presensi);
                            $evaluations['STS 1'] = $stsEval;
                            $updatePayload['sts_1'] = $stsEval['asesmen'];
                            $stats['upd_sts_saved']++;
                        }

                        // Nilai SAS (hanya perbarui jika kolom SAS di file terisi!)
                        if (!empty($slot['sas']['present']) && !empty($slot['sas']['valid'])) {
                            $sasEval = $this->buildSlotEval($slot['sas'], $ekskul, $presensi);
                            $evaluations['SAS'] = $sasEval;
                            $updatePayload['sas'] = $sasEval['asesmen'];
                            $stats['upd_sas_saved']++;
                        }

                        if (!empty($evaluations)) {
                            $summaryEval = $evaluations['SAT']
                                ?? $evaluations['STS 2']
                                ?? $evaluations['SAS']
                                ?? $evaluations['STS 1']
                                ?? null;

                            if ($summaryEval) {
                                $updatePayload['nilai_angka'] = $summaryEval['nilai_akhir'];
                                $updatePayload['nilai_huruf'] = $summaryEval['nilai_huruf'];
                                $updatePayload['deskripsi'] = $summaryEval['deskripsi'];
                            }
                            $updatePayload['evaluations'] = $evaluations;
                        }

                        $anggota->update($updatePayload);
                        $stats['upd_memberships_synced']++;
                    }

                    if ($replaceChoices && !empty($targetUpdIds)) {
                        EkstrakurikulerAnggota::where('siswa_id', $siswaId)
                            ->where('semester_id', $semesterId)
                            ->where('status_keanggotaan', 'aktif')
                            ->whereNotIn('ekstrakurikuler_id', $targetUpdIds)
                            ->whereHas('ekstrakurikuler', fn($q) => $q->where('is_wajib', false))
                            ->update([
                                'status_keanggotaan' => 'pindah',
                                'catatan_pindah' => 'Diperbarui melalui Import Master Gabungan',
                            ]);
                    }
                }

                // 2. Sinkronisasi Seni Budaya
                if ($syncSenbud && !empty($row['senbud'])) {
                    $sbMeta = $row['senbud'];
                    $sbName = $sbMeta['nama'];
                    if (!isset($senbudModels[$sbName])) {
                        $senbudModels[$sbName] = $this->findOrCreateSenbudMaster($sbMeta);
                    }
                    $cabang = $senbudModels[$sbName];
                    $this->seniBudayaService->enrollStudent($siswaId, $cabang->id, $semesterId);
                    $stats['senbud_synced']++;
                }

                // 3. Sinkronisasi Mapel Pilihan
                if ($syncMapil && !empty($row['mapil'])) {
                    $mpMeta = $row['mapil'];
                    $mpName = $mpMeta['nama'];
                    if (!isset($mapilModels[$mpName])) {
                        $mapilModels[$mpName] = $this->findOrCreateMapilMaster($mpMeta, $tahunAjaranId);
                    }
                    $mapil = $mapilModels[$mpName];

                    if ($replaceChoices && $tahunAjaranId) {
                        MapelPilihanAnggota::where('siswa_id', $siswaId)
                            ->where('tahun_ajaran_id', $tahunAjaranId)
                            ->where('mapel_pilihan_id', '!=', $mapil->id)
                            ->delete();
                    }

                    MapelPilihanAnggota::updateOrCreate(
                        [
                            'mapel_pilihan_id' => $mapil->id,
                            'siswa_id' => $siswaId,
                        ],
                        [
                            'tahun_ajaran_id' => $tahunAjaranId,
                            'status' => 'aktif',
                        ]
                    );
                    $stats['mapil_synced']++;
                }
            }

            // 4. Auto-Enroll Pramuka Wajib Kelas X
            if ($autoPramuka) {
                $pramukaRes = $this->ekskulService->autoEnrollPramukaKelasX($semesterId);
                $stats['pramuka_enrolled'] = (int) ($pramukaRes['count'] ?? 0);
            }

            return $stats;
        });
    }

    /**
     * Generate template Excel Master Gabungan berformat identik dengan CSV sekolah
     */
    public function generateMasterTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Master UPD Senbud');

        $headers = [
            'No', 'NIS', 'NAMA',
            'UPD 1', 'NILAI 1 (STS)', 'NILAI 1 (SAS)',
            'UPD 2', 'NILAI 2 (STS)', 'NILAI 2 (SAS)',
            'NAMA SENBUD', 'MAPEL PILIHAN',
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'];

        foreach ($headers as $idx => $title) {
            $sheet->setCellValue($cols[$idx] . '1', $title);
        }

        $sheet->getStyle('A1:K1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E40AF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $siswas = Siswa::with('rombel')
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
            ->whereHas('rombel', fn($q) => $q->whereIn('tingkat', ['X', 'XI']))
            ->orderBy('nama')
            ->get();

        $row = 2;
        foreach ($siswas as $idx => $s) {
            $sheet->setCellValue('A' . $row, $idx + 1);
            $sheet->setCellValueExplicit('B' . $row, (string) ($s->nipd ?? $s->nisn ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, $s->nama);
            $row++;
        }

        $lastRow = max(2, $row - 1);
        $sheet->getStyle('A2:K' . $lastRow)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E5E7EB']]],
        ]);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Referensi Master & 7 Predikat
        $ref = $spreadsheet->createSheet();
        $ref->setTitle('Referensi');
        $ref->setCellValue('A1', 'Daftar UPD Pilihan');
        $ref->setCellValue('B1', '7 Skala Predikat UPD');
        $ref->setCellValue('C1', 'Cabang Seni Budaya');
        $ref->setCellValue('D1', 'Mapel Pilihan');
        $ref->getStyle('A1:D1')->getFont()->setBold(true);

        $updList = Ekstrakurikuler::where('is_active', true)->where('is_wajib', false)->orderBy('nama')->pluck('nama')->values();
        $predList = collect(EkstrakurikulerService::PREDIKAT_LIST);
        $sbList = SeniBudaya::where('is_active', true)->orderBy('nama')->pluck('nama')->values();
        $mpList = MapelPilihan::where('is_active', true)->orderBy('nama')->pluck('nama')->values();

        $maxRows = max($updList->count(), $predList->count(), $sbList->count(), $mpList->count());
        for ($i = 0; $i < $maxRows; $i++) {
            $r = $i + 2;
            if (isset($updList[$i])) {
                $ref->setCellValue('A' . $r, $updList[$i]);
            }
            if (isset($predList[$i])) {
                $ref->setCellValue('B' . $r, $predList[$i]);
            }
            if (isset($sbList[$i])) {
                $ref->setCellValue('C' . $r, $sbList[$i]);
            }
            if (isset($mpList[$i])) {
                $ref->setCellValue('D' . $r, $mpList[$i]);
            }
        }

        foreach (range('A', 'D') as $col) {
            $ref->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    protected function buildSlotEval(array $parsed, Ekstrakurikuler $ekskul, float $presensi): array
    {
        if (!empty($parsed['is_manual']) || $parsed['numeric'] === null) {
            return $this->ekskulService->buildEvaluationFromPredikat(
                (string) $parsed['predikat'],
                $ekskul->nama,
                $presensi
            );
        }

        $asesmen = (float) $parsed['numeric'];
        $bobotPresensi = $ekskul->bobot_presensi ?? 30;
        $bobotPenilaian = $ekskul->bobot_penilaian ?? 70;
        $finalScore = round((($presensi * $bobotPresensi) / 100) + (($asesmen * $bobotPenilaian) / 100), 2);
        $predikat = $this->ekskulService->resolvePredikatFromScore(
            $finalScore,
            (int) ($ekskul->threshold_a ?? 90),
            (int) ($ekskul->threshold_b ?? 80),
            (int) ($ekskul->threshold_c ?? 70)
        );

        return [
            'asesmen' => $asesmen,
            'nilai_presensi' => $presensi,
            'nilai_akhir' => $finalScore,
            'nilai_huruf' => $predikat,
            'deskripsi' => $this->ekskulService->defaultDeskripsiForPredikat($predikat, $ekskul->nama),
            'predikat_manual' => false,
        ];
    }

    protected function ensurePramukaMaster(): Ekstrakurikuler
    {
        $pramuka = Ekstrakurikuler::where('is_wajib', true)
            ->orWhere('nama', 'like', '%Pramuka%')
            ->first();

        if ($pramuka) {
            if (!$pramuka->is_active || !$pramuka->is_wajib) {
                $pramuka->update(['is_active' => true, 'is_wajib' => true]);
            }
            return $pramuka;
        }

        return Ekstrakurikuler::create([
            'nama' => 'Pramuka (Wajib)',
            'is_active' => true,
            'is_wajib' => true,
            'hari_latihan' => 'Jumat',
            'jam_mulai' => '15:30:00',
            'jam_selesai' => '17:00:00',
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'threshold_a' => 90,
            'threshold_b' => 80,
            'threshold_c' => 70,
            'deskripsi' => 'Kegiatan kepramukaan wajib bagi seluruh peserta didik tingkat X.',
        ]);
    }

    protected function findOrCreateUpdMaster(string $nama, bool $isWajib = false): Ekstrakurikuler
    {
        $existing = Ekstrakurikuler::whereRaw('LOWER(nama) = ?', [strtolower($nama)])->first();
        if ($existing) {
            if (!$existing->is_active) {
                $existing->update(['is_active' => true]);
            }
            return $existing;
        }

        return Ekstrakurikuler::create([
            'nama' => $nama,
            'is_active' => true,
            'is_wajib' => $isWajib,
            'hari_latihan' => 'Jumat',
            'jam_mulai' => '15:30:00',
            'jam_selesai' => '17:00:00',
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'threshold_a' => 90,
            'threshold_b' => 80,
            'threshold_c' => 70,
            'deskripsi' => "Kegiatan Unit Pengembangan Diri (UPD) {$nama}.",
        ]);
    }

    protected function findOrCreateSenbudMaster(array $meta): SeniBudaya
    {
        $existing = SeniBudaya::whereRaw('LOWER(nama) = ?', [strtolower($meta['nama'])])
            ->orWhere('kode', $meta['kode'])
            ->first();

        if ($existing) {
            if (!$existing->is_active || $existing->nama !== $meta['nama']) {
                $existing->update([
                    'nama' => $meta['nama'],
                    'is_active' => true,
                ]);
            }
            return $existing;
        }

        return SeniBudaya::create([
            'kode' => $meta['kode'],
            'nama' => $meta['nama'],
            'kkm' => 75,
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'is_active' => true,
            'deskripsi' => "Pembinaan mata pelajaran Seni Budaya cabang {$meta['nama']}.",
        ]);
    }

    protected function findOrCreateMapilMaster(array $meta, ?int $tahunAjaranId): MapelPilihan
    {
        $existing = MapelPilihan::where('kode', $meta['kode'])
            ->orWhereRaw('LOWER(nama) = ?', [strtolower($meta['nama'])])
            ->first();

        if ($existing) {
            $updates = ['is_active' => true];
            if ($existing->nama !== $meta['nama']) {
                $updates['nama'] = $meta['nama'];
            }
            if (empty($existing->tahun_ajaran_id) && $tahunAjaranId) {
                $updates['tahun_ajaran_id'] = $tahunAjaranId;
            }
            $existing->update($updates);
            return $existing;
        }

        return MapelPilihan::create([
            'tahun_ajaran_id' => $tahunAjaranId,
            'kode' => $meta['kode'],
            'nama' => $meta['nama'],
            'tingkats' => $meta['tingkats'] ?? ['XI'],
            'kkm_default' => 75,
            'jp' => 2,
            'is_active' => true,
        ]);
    }

    protected function loadTabularRows(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new \InvalidArgumentException("File tidak ditemukan: {$filePath}");
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'csv' || $ext === 'txt') {
            $content = file_get_contents($filePath);
            $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // Strip UTF-8 BOM
            $lines = preg_split('/\r\n|\r|\n/', $content);
            $firstLine = $lines[0] ?? '';
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

            $rows = [];
            foreach ($lines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $rows[] = str_getcsv($line, $delimiter);
            }
            return $rows;
        }

        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $spreadsheet = $reader->load($filePath);
        } catch (\Throwable) {
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
            $spreadsheet = $reader->load($filePath);
        }

        return $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
    }

    protected function detectHeaderColumns(array $rawRows): array
    {
        $maxScan = min(15, count($rawRows));
        for ($i = 0; $i < $maxScan; $i++) {
            $row = $rawRows[$i];
            $normalized = array_map(fn($c) => strtoupper($this->cleanText((string) $c)), $row);

            $hasNama = in_array('NAMA', $normalized, true) || in_array('NAMA SISWA', $normalized, true);
            $hasTarget = in_array('UPD 1', $normalized, true)
                || in_array('NAMA SENBUD', $normalized, true)
                || in_array('SENBUD', $normalized, true)
                || in_array('MAPEL PILIHAN', $normalized, true);

            if (!$hasNama || !$hasTarget) {
                continue;
            }

            $map = [];
            $nisCols = [];
            foreach ($normalized as $colIdx => $colName) {
                if ($colName === 'NIS' || $colName === 'NIPD' || $colName === 'NIS / NIPD') {
                    $nisCols[] = $colIdx;
                } elseif ($colName === 'NAMA' || $colName === 'NAMA SISWA') {
                    $map['nama'] = $colIdx;
                } elseif ($colName === 'UPD 1') {
                    $map['upd_1'] = $colIdx;
                } elseif ($colName === 'NILAI 1 (STS)') {
                    $map['nilai_1_sts'] = $colIdx;
                } elseif ($colName === 'NILAI 1 (SAS)') {
                    $map['nilai_1_sas'] = $colIdx;
                } elseif ($colName === 'UPD 2') {
                    $map['upd_2'] = $colIdx;
                } elseif ($colName === 'NILAI 2 (STS)') {
                    $map['nilai_2_sts'] = $colIdx;
                } elseif ($colName === 'NILAI 2 (SAS)') {
                    $map['nilai_2_sas'] = $colIdx;
                } elseif ($colName === 'NAMA SENBUD' || $colName === 'SENBUD' || $colName === 'CABANG SENI BUDAYA') {
                    $map['senbud'] = $colIdx;
                } elseif ($colName === 'MAPEL PILIHAN' || $colName === 'MAPIL') {
                    $map['mapil'] = $colIdx;
                }
            }

            // Jika kolom 0 & 1 sama-sama berlabel "NIS" (kolom 0 = nomor urut, kolom 1 = NIPD), pilih kolom ke-2
            if (!empty($nisCols)) {
                $map['nis'] = count($nisCols) > 1 ? $nisCols[1] : $nisCols[0];
            }

            return [$i, $map];
        }

        return [null, []];
    }

    protected function cellAt(array $row, ?int $idx): string
    {
        if ($idx === null || !array_key_exists($idx, $row)) {
            return '';
        }

        return $this->cleanText((string) $row[$idx]);
    }

    protected function cleanText(?string $val): string
    {
        if ($val === null) {
            return '';
        }

        return trim(preg_replace('/\s+/', ' ', $val));
    }
}
