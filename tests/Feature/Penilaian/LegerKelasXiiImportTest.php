<?php

namespace Tests\Feature\Penilaian;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Models\TujuanPembelajaran;
use App\Modules\Penilaian\Services\LegerSemesterExcelImportService;
use App\Modules\Rapor\Services\RaporScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegerKelasXiiImportTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixture(): array
    {
        $ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $ta->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        PengaturanPenilaian::create([
            'tahun_ajaran_id' => $ta->id,
            'bobot_tp' => 50,
            'bobot_sts' => 30,
            'bobot_nh' => 20,
            'kkm_default' => 75,
        ]);

        $jurusan = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG', 'is_active' => true]);
        $kelompokA = KelompokMapel::firstOrCreate(['kode' => 'A'], ['nama' => 'Muatan Umum', 'urutan' => 1]);
        $kelompokB = KelompokMapel::firstOrCreate(['kode' => 'B'], ['nama' => 'Muatan Kejuruan', 'urutan' => 2]);

        $pegawai = Pegawai::create([
            'nama_lengkap' => 'Guru Uji',
            'nip' => '19900101',
            'is_active' => true,
        ]);

        $rombelXii = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $jurusan->id,
            'nama' => 'XII PPLG 1',
            'tingkat' => 'XII',
        ]);
        $rombelXi = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $jurusan->id,
            'nama' => 'XI PPLG 1',
            'tingkat' => 'XI',
        ]);

        $siswaA = Siswa::create([
            'nama' => 'Siswa Lengkap 9M1',
            'nipd' => '12400001',
            'nisn' => '0080000001',
            'rombel_id' => $rombelXii->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        $siswaB = Siswa::create([
            'nama' => 'Siswa Kosong 9M1',
            'nipd' => '12400002',
            'nisn' => '0080000002',
            'rombel_id' => $rombelXii->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        Siswa::create([
            'nama' => 'Siswa Pindah',
            'nipd' => '12400003',
            'nisn' => '0080000003',
            'rombel_id' => $rombelXii->id,
            'is_active' => false,
            'status' => 'pindah',
        ]);
        $siswaXi = Siswa::create([
            'nama' => 'Siswa XI Ketat',
            'nipd' => '12500001',
            'nisn' => '0090000001',
            'rombel_id' => $rombelXi->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);

        $bind = Mapel::create(['kode' => 'BIND', 'nama' => 'Bahasa Indonesia', 'kelompok' => 'A', 'kelompok_mapel_id' => $kelompokA->id, 'kkm_default' => 75, 'urutan' => 1]);
        $pdps = Mapel::create(['kode' => 'PDPS', 'nama' => 'Pendidikan Pancasila', 'kelompok' => 'A', 'kelompok_mapel_id' => $kelompokA->id, 'kkm_default' => 75, 'urutan' => 2]);
        $kik = Mapel::create(['kode' => 'KIK', 'nama' => 'Kreativitas, Inovasi, dan Kewirausahaan', 'kelompok' => 'B', 'kelompok_mapel_id' => $kelompokB->id, 'kkm_default' => 75, 'urutan' => 3]);
        $kkpp = Mapel::create(['kode' => 'KKPP', 'nama' => 'Konsentrasi Keahlian PPLG', 'kelompok' => 'B', 'kelompok_mapel_id' => $kelompokB->id, 'kkm_default' => 75, 'urutan' => 4]);

        $createPmWithTps = function (Rombel $rombel, Mapel $mapel) use ($semester, $pegawai) {
            $pm = PenugasanMengajar::create([
                'rombel_id' => $rombel->id,
                'mapel_id' => $mapel->id,
                'pegawai_id' => $pegawai->id,
                'semester_id' => $semester->id,
                'jp' => 4,
            ]);
            foreach ([1 => ['AH 1', '9M1'], 2 => ['AH 2', '9M1'], 3 => ['AH 3', '9M2'], 4 => ['AH 4', '9M2']] as $no => [$ah, $per]) {
                TujuanPembelajaran::create([
                    'penugasan_mengajar_id' => $pm->id,
                    'kode' => "TP {$no}",
                    'target_periode' => $per,
                    'alokasi_ah' => $ah,
                    'deskripsi' => "Menguasai kompetensi {$mapel->kode} {$no}",
                    'urutan' => $no,
                    'is_active' => true,
                ]);
            }
            return $pm;
        };

        return [
            'ta' => $ta,
            'semester' => $semester,
            'siswaA' => $siswaA,
            'siswaB' => $siswaB,
            'siswaXi' => $siswaXi,
            'pmBindXii' => $createPmWithTps($rombelXii, $bind),
            'pmPdpsXii' => $createPmWithTps($rombelXii, $pdps),
            'pmKikXii' => $createPmWithTps($rombelXii, $kik),
            'pmKkppXii' => $createPmWithTps($rombelXii, $kkpp),
            'pmBindXi' => $createPmWithTps($rombelXi, $bind),
        ];
    }

    public function test_csv_xii_imports_bind_without_sts_skips_inactive_and_equalizes_missing_9m1(): void
    {
        $f = $this->seedFixture();

        // Build minimal XII CSV mimicking BIND (no STS column) + KONSENTRASI KEAHLIAN (skipped on XII)
        // Cols 1..6: meta; Cols 7..25: BIND without STS; Cols 26..45: KONSENTRASI KEAHLIAN
        $r1 = [];
        $r2 = array_fill(0, 46, '');
        foreach ([0 => 'NO', 1 => 'NIS', 2 => 'NAMA', 3 => 'ROMBEL', 4 => 'RAYON', 5 => 'NISN', 6 => 'BAHASA INDONESIA', 25 => 'KONSENTRASI KEAHLIAN'] as $idx => $lbl) {
            $r2[$idx] = $lbl;
        }

        $r3 = array_fill(0, 46, '');
        // BIND 9M1 (0-based 7..13, no STS!) + 9M2 (0-based 14..24)
        $r3[6] = 'NA Sem 2';
        $r3[7] = 'ASESMENT FORMATIF';
        $r3[11] = 'SUMATIF';
        $r3[14] = 'ASESMENT FORMATIF';
        $r3[18] = 'SUMATIF';
        $r3[21] = 'SAS';
        // KKPP at 0-based 25..45
        $r3[26] = 'ASESMENT FORMATIF';
        $r3[30] = 'SUMATIF';
        $r3[33] = 'STS';
        $r3[35] = 'ASESMENT FORMATIF';
        $r3[39] = 'SUMATIF';
        $r3[42] = 'SAS';

        $r4 = array_fill(0, 46, '');
        $r5 = array_map('strval', range(1, 46));

        $makeStudentRow = function (int $no, string $nis, string $nama, bool $has9m1) {
            $row = array_fill(0, 46, '');
            $row[0] = (string) $no;
            $row[1] = $nis;
            $row[2] = $nama;
            $row[3] = 'XII PPLG';
            $row[4] = 'R1';
            $row[5] = '001';
            if ($has9m1) {
                $row[7] = '80'; // BIND 9M1 TP1
                $row[8] = '82'; // BIND 9M1 TP2
                $row[11] = '84'; // BIND AH1
                $row[12] = '86'; // BIND AH2
            }
            $row[14] = '90'; // BIND 9M2 TP1
            $row[15] = '92'; // BIND 9M2 TP2
            $row[18] = '88'; // BIND AH3
            $row[19] = '90'; // BIND AH4
            $row[21] = '86'; // BIND SAS
            $row[26] = '42'; // KKPP 9M1 partial (should be skipped on XII CSV!)
            return $row;
        };

        $rows = [
            $r1,
            $r2,
            $r3,
            $r4,
            $r5,
            $makeStudentRow(1, '12400001', 'Siswa Lengkap 9M1', true),
            $makeStudentRow(2, '12400002', 'Siswa Kosong 9M1', false),
            $makeStudentRow(3, '12400003', 'Siswa Pindah', true),
        ];

        $tmpCsv = sys_get_temp_dir() . '/test_leger_xii_' . uniqid() . '.csv';
        $fh = fopen($tmpCsv, 'w');
        foreach ($rows as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);

        try {
            $res = app(LegerSemesterExcelImportService::class)->import($tmpCsv, $f['semester'], commit: true, csvTingkat: 'XII');

            $this->assertSame(2, $res['stats']['students_matched']['XII']);
            $this->assertCount(1, $res['stats']['students_skipped_inactive']);
            $this->assertSame(2, $res['stats']['subject_summary']['XII | BIND']['na_sem_computed']);
            $this->assertArrayNotHasKey('XII | KKPP', $res['stats']['subject_summary']);

            // Siswa A keeps original 9M1 TP1 (80) & gets STS = SAS (86)
            $tp1 = $f['pmBindXii']->tujuanPembelajarans()->where('urutan', 1)->first();
            $this->assertEquals(80.0, (float) NilaiFormatif::where('siswa_id', $f['siswaA']->id)->where('tujuan_pembelajaran_id', $tp1->id)->value('nilai'));
            $this->assertEquals(86.0, (float) NilaiSumatif::where('siswa_id', $f['siswaA']->id)->where('penugasan_mengajar_id', $f['pmBindXii']->id)->value('sts'));

            // Siswa B gets 9M1 equalized from 9M2 (TP1 = 90, NH 9M1 = 89, STS = 86)
            $this->assertEquals(90.0, (float) NilaiFormatif::where('siswa_id', $f['siswaB']->id)->where('tujuan_pembelajaran_id', $tp1->id)->value('nilai'));
            $this->assertEquals(89.0, (float) NilaiHarian::where('siswa_id', $f['siswaB']->id)->where('penugasan_mengajar_id', $f['pmBindXii']->id)->where('target_periode', '9M1')->value('nilai'));
            $this->assertEquals(86.0, (float) NilaiSumatif::where('siswa_id', $f['siswaB']->id)->where('penugasan_mengajar_id', $f['pmBindXii']->id)->value('sts'));

            // KKPP CSV score must NOT be imported for XII
            $this->assertSame(0, NilaiFormatif::whereIn('tujuan_pembelajaran_id', $f['pmKkppXii']->tujuanPembelajarans()->pluck('id'))->count());
        } finally {
            @unlink($tmpCsv);
        }
    }

    public function test_xii_ganjil_flexible_fallback_vs_strict_xi_and_meldn(): void
    {
        $f = $this->seedFixture();
        $raporSvc = app(RaporScoreService::class);

        // 1. PDPS XII: SAS-only (84) without Formatif/NH
        NilaiSumatif::create(['siswa_id' => $f['siswaA']->id, 'penugasan_mengajar_id' => $f['pmPdpsXii']->id, 'sts' => 84, 'sas' => 84]);

        // 2. KIK XII: Formatif (80) + NH (80) without STS/SAS
        foreach ($f['pmKikXii']->tujuanPembelajarans as $tp) {
            NilaiFormatif::create(['siswa_id' => $f['siswaA']->id, 'tujuan_pembelajaran_id' => $tp->id, 'nilai' => 80]);
        }
        NilaiHarian::create(['siswa_id' => $f['siswaA']->id, 'penugasan_mengajar_id' => $f['pmKikXii']->id, 'target_periode' => '9M1', 'nilai' => 80]);
        NilaiHarian::create(['siswa_id' => $f['siswaA']->id, 'penugasan_mengajar_id' => $f['pmKikXii']->id, 'target_periode' => '9M2', 'nilai' => 80]);

        // 3. KKPP XII missing 9M2/SAS stays null
        $kkTp1 = $f['pmKkppXii']->tujuanPembelajarans()->where('urutan', 1)->first();
        NilaiFormatif::create(['siswa_id' => $f['siswaA']->id, 'tujuan_pembelajaran_id' => $kkTp1->id, 'nilai' => 85]);

        // 4. MEL-DN XII with 9M1 Formatif+NH only (no 9M2/SAS) stays null ('-')
        $melDn = MapelPilihan::create([
            'tahun_ajaran_id' => $f['ta']->id,
            'kode' => 'MEL-DN',
            'nama' => 'Kelas Melanjutkan Dalam Negeri',
            'tingkats' => ['XI', 'XII'],
            'kkm_default' => 75,
            'is_active' => true,
        ]);
        MapelPilihanAnggota::create(['mapel_pilihan_id' => $melDn->id, 'siswa_id' => $f['siswaA']->id, 'tahun_ajaran_id' => $f['ta']->id, 'status' => 'aktif']);
        $mpTp1 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $melDn->id,
            'semester_id' => $f['semester']->id,
            'kode_tp' => 'TP 1',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
            'deskripsi_tp' => 'Persiapan PTN',
        ]);
        NilaiMapelPilihanFormatif::create(['mapel_pilihan_id' => $melDn->id, 'siswa_id' => $f['siswaA']->id, 'semester_id' => $f['semester']->id, 'mapel_pilihan_tp_id' => $mpTp1->id, 'kode_ah' => 'AH 1', 'nilai' => 80]);
        NilaiMapelPilihanHarian::create(['mapel_pilihan_id' => $melDn->id, 'siswa_id' => $f['siswaA']->id, 'target_periode' => '9M1', 'nilai' => 80]);

        $recsXii = $raporSvc->getPemerintahAcademicRecords($f['siswaA'], $f['semester']);
        $byKode = $recsXii->keyBy(fn ($r) => $r->mapel->kode);

        $this->assertEquals(84.0, (float) $byKode['PDPS']->nilai_akhir);
        $this->assertNotEmpty($byKode['PDPS']->deskripsi_tertinggi);
        $this->assertEquals(80.0, (float) $byKode['KIK']->nilai_akhir);
        $this->assertNull($byKode['KKPP']->nilai_akhir);
        $this->assertNull($byKode['MEL-DN']->nilai_akhir);

        // 5. XI BIND without STS MUST remain null (strict rule intact)
        foreach ($f['pmBindXi']->tujuanPembelajarans as $tp) {
            NilaiFormatif::create(['siswa_id' => $f['siswaXi']->id, 'tujuan_pembelajaran_id' => $tp->id, 'nilai' => 85]);
        }
        NilaiHarian::create(['siswa_id' => $f['siswaXi']->id, 'penugasan_mengajar_id' => $f['pmBindXi']->id, 'target_periode' => '9M1', 'nilai' => 85]);
        NilaiHarian::create(['siswa_id' => $f['siswaXi']->id, 'penugasan_mengajar_id' => $f['pmBindXi']->id, 'target_periode' => '9M2', 'nilai' => 85]);
        NilaiSumatif::create(['siswa_id' => $f['siswaXi']->id, 'penugasan_mengajar_id' => $f['pmBindXi']->id, 'sts' => null, 'sas' => 85]);

        $recsXi = $raporSvc->getPemerintahAcademicRecords($f['siswaXi'], $f['semester']);
        $this->assertNull($recsXi->firstWhere('mapel.kode', 'BIND')->nilai_akhir);
    }
}
