<?php

namespace Tests\Feature\Rapor;

use App\Enums\StatusAbsensi;
use App\Models\User;
use App\Modules\Absensi\Models\AbsensiHarian;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\StrukturKurikulum;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Models\TujuanPembelajaran;
use App\Modules\Penilaian\Services\LegerSemesterExcelImportService;
use App\Modules\Rapor\Services\RaporScoreService;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use App\Modules\Sistem\Models\School;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaporPemerintahAlignmentTest extends TestCase
{
    use RefreshDatabase;

    protected TahunAjaran $ta;
    protected Semester $semGanjil;
    protected Jurusan $jurusan;
    protected Rombel $rombelX;
    protected Rombel $rombelXI;
    protected Rayon $rayonManual;
    protected Siswa $siswaX;
    protected Siswa $siswaXI;
    protected KelompokMapel $kelA;
    protected KelompokMapel $kelB;
    protected KelompokMapel $kelC;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        School::create(School::defaults());

        PengaturanPenilaian::create([
            'bobot_tp' => 40,
            'bobot_nh' => 30,
            'bobot_sts' => 30,
            'nh_default_value' => 100.0,
            'predikat_intervals' => PengaturanPenilaian::defaultIntervals(),
        ]);

        $this->ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $this->semGanjil = Semester::create(['tahun_ajaran_id' => $this->ta->id, 'semester' => 'ganjil', 'is_active' => true]);
        $this->jurusan = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG']);

        $this->rombelX = Rombel::create([
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $this->jurusan->id,
            'tingkat' => 'X',
            'nomor_urut' => 1,
            'nama' => 'X PPLG 1',
        ]);
        $this->rombelXI = Rombel::create([
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $this->jurusan->id,
            'tingkat' => 'XI',
            'nomor_urut' => 1,
            'nama' => 'XI PPLG 1',
        ]);

        $this->rayonManual = Rayon::create([
            'nama' => 'Alik 3',
            'wilayah_cakupan' => 'Al-Ikrom 3',
            'pembimbing_id' => null,
            'pembimbing_nama_manual' => 'Ustadz Manual, S.Pd.',
        ]);

        $this->siswaX = Siswa::create([
            'nama' => 'Siswa Kelas X',
            'nipd' => '12609001',
            'nisn' => '0109000001',
            'rombel_id' => $this->rombelX->id,
            'rayon_id' => $this->rayonManual->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
        $this->siswaXI = Siswa::create([
            'nama' => 'Siswa Kelas XI',
            'nipd' => '12509001',
            'nisn' => '0099000001',
            'rombel_id' => $this->rombelXI->id,
            'rayon_id' => $this->rayonManual->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->kelA = KelompokMapel::firstOrCreate(['kode' => 'A'], ['nama' => 'Muatan Umum', 'urutan' => 1]);
        $this->kelB = KelompokMapel::firstOrCreate(['kode' => 'B'], ['nama' => 'Muatan Kejuruan', 'urutan' => 2]);
        $this->kelC = KelompokMapel::firstOrCreate(['kode' => 'C'], ['nama' => 'Muatan Lokal', 'urutan' => 3]);
    }

    public function test_below_kkm_uses_pure_rounded_average_and_concise_two_part_narration(): void
    {
        $mtk = Mapel::create([
            'kode' => 'MATE',
            'nama' => 'Matematika',
            'kelompok' => 'umum',
            'kelompok_mapel_id' => $this->kelA->id,
            'kkm_default' => 75,
            'urutan' => 1,
        ]);
        StrukturKurikulum::create([
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $this->jurusan->id,
            'tingkat' => 'X',
            'mapel_id' => $mtk->id,
            'jp_ganjil' => 4,
            'jp_genap' => 4,
            'urutan' => 1,
        ]);
        $pm = PenugasanMengajar::create([
            'semester_id' => $this->semGanjil->id,
            'rombel_id' => $this->rombelX->id,
            'mapel_id' => $mtk->id,
            'jp' => 4,
        ]);

        $tp1 = TujuanPembelajaran::create([
            'penugasan_mengajar_id' => $pm->id,
            'target_periode' => '9M1',
            'alokasi_ah' => 'AH 1',
            'urutan' => 1,
            'kode' => 'TP 1',
            'deskripsi' => 'Murid mampu memahami eksponen dan logaritma.',
        ]);
        $tp2 = TujuanPembelajaran::create([
            'penugasan_mengajar_id' => $pm->id,
            'target_periode' => '9M2',
            'alokasi_ah' => 'AH 3',
            'urutan' => 2,
            'kode' => 'TP 2',
            'deskripsi' => 'Murid mampu mengolah data statistik.',
        ]);
        $tpSynth = TujuanPembelajaran::create([
            'penugasan_mengajar_id' => $pm->id,
            'target_periode' => '9M2',
            'alokasi_ah' => 'AH 4',
            'urutan' => 3,
            'kode' => 'TP 3',
            'deskripsi' => LegerSemesterExcelImportService::PLACEHOLDER_TP_DESC,
        ]);

        // 9M1: TP=85, NH=80, STS=70.83 -> 40%*85 + 30%*80 + 30%*70.83 = 34 + 24 + 21.25 = 79.25
        NilaiFormatif::create(['siswa_id' => $this->siswaX->id, 'tujuan_pembelajaran_id' => $tp1->id, 'nilai' => 85]);
        NilaiHarian::create(['siswa_id' => $this->siswaX->id, 'penugasan_mengajar_id' => $pm->id, 'target_periode' => '9M1', 'nilai' => 80]);
        // 9M2: avg(TP2=50, TP3=50)=50, NH=52.73, SAS=11 -> 20 + 15.82 + 3.3 = 39.12
        NilaiFormatif::create(['siswa_id' => $this->siswaX->id, 'tujuan_pembelajaran_id' => $tp2->id, 'nilai' => 50]);
        NilaiFormatif::create(['siswa_id' => $this->siswaX->id, 'tujuan_pembelajaran_id' => $tpSynth->id, 'nilai' => 50]);
        NilaiHarian::create(['siswa_id' => $this->siswaX->id, 'penugasan_mengajar_id' => $pm->id, 'target_periode' => '9M2', 'nilai' => 52.73]);
        NilaiSumatif::create(['siswa_id' => $this->siswaX->id, 'penugasan_mengajar_id' => $pm->id, 'sts' => 70.83, 'sas' => 11]);

        $records = app(RaporScoreService::class)->getPemerintahAcademicRecords($this->siswaX, $this->semGanjil);
        $row = $records->firstWhere('mapel_nama', 'Matematika');

        $this->assertNotNull($row);
        // Pure average ROUND((79.25 + 39.12) / 2) = 59, NOT MIN = 11!
        $this->assertEquals(59.0, $row->nilai_akhir);
        $this->assertStringContainsString('Menunjukkan penguasaan yang baik dalam memahami eksponen dan logaritma.', $row->deskripsi_tertinggi);
        $this->assertStringContainsString('Perlu bimbingan dalam mengolah data statistik.', $row->deskripsi_terendah);
        $this->assertStringNotContainsString('Menunggu deskripsi', $row->deskripsi_tertinggi . $row->deskripsi_terendah);
    }

    public function test_team_teaching_consolidation_senbud_class_x_only_pbp_excluded_and_mapil_in_kelompok_b(): void
    {
        $seni = Mapel::create(['kode' => 'SENI', 'nama' => 'Seni Budaya', 'kelompok' => 'umum', 'kelompok_mapel_id' => $this->kelA->id, 'urutan' => 6]);
        $dpkr = Mapel::create(['kode' => 'DPKR', 'nama' => 'Dasar Program Keahlian PPLG', 'kelompok' => 'kejuruan', 'kelompok_mapel_id' => $this->kelB->id, 'urutan' => 1]);
        $pbp = Mapel::create(['kode' => 'PBP', 'nama' => 'Pembelajaran Berbasis Proyek', 'kelompok' => 'kejuruan', 'kelompok_mapel_id' => $this->kelB->id, 'urutan' => 2]);
        $sunda = Mapel::create(['kode' => 'SUNDA', 'nama' => 'Bahasa Sunda', 'kelompok' => 'muatan_lokal', 'kelompok_mapel_id' => $this->kelC->id, 'urutan' => 1]);

        foreach ([$seni, $dpkr, $pbp, $sunda] as $m) {
            StrukturKurikulum::create([
                'tahun_ajaran_id' => $this->ta->id,
                'jurusan_id' => $this->jurusan->id,
                'tingkat' => 'X',
                'mapel_id' => $m->id,
                'jp_ganjil' => 2,
                'jp_genap' => 2,
                'urutan' => $m->urutan,
            ]);
        }
        // XI includes DPKR, SUNDA, SENI (per school alignment) and PBP (excluded on Pemerintah)
        foreach ([$dpkr, $pbp, $sunda, $seni] as $m) {
            StrukturKurikulum::create([
                'tahun_ajaran_id' => $this->ta->id,
                'jurusan_id' => $this->jurusan->id,
                'tingkat' => 'XI',
                'mapel_id' => $m->id,
                'jp_ganjil' => 2,
                'jp_genap' => 2,
                'urutan' => $m->urutan,
            ]);
        }

        // Duplicate team-teaching PMs for X DPKR
        $g1 = Pegawai::create(['nama_lengkap' => 'Guru Utama', 'jenis_kelamin' => 'L', 'is_active' => true]);
        $g2 = Pegawai::create(['nama_lengkap' => 'Guru Kedua', 'jenis_kelamin' => 'L', 'is_active' => true]);
        PenugasanMengajar::create(['semester_id' => $this->semGanjil->id, 'rombel_id' => $this->rombelX->id, 'mapel_id' => $dpkr->id, 'pegawai_id' => $g1->id, 'jp' => 8]);
        PenugasanMengajar::create(['semester_id' => $this->semGanjil->id, 'rombel_id' => $this->rombelX->id, 'mapel_id' => $dpkr->id, 'pegawai_id' => $g2->id, 'jp' => 4]);

        // Enroll both X and XI in Seni Budaya branch
        $teater = SeniBudaya::create(['kode' => 'TEATER', 'nama' => 'Teater', 'kkm' => 75, 'bobot_presensi' => 0, 'bobot_penilaian' => 100, 'is_active' => true]);
        SeniBudayaAnggota::create(['seni_budaya_id' => $teater->id, 'siswa_id' => $this->siswaX->id, 'semester_id' => $this->semGanjil->id, 'status_keanggotaan' => 'aktif']);
        SeniBudayaAnggota::create(['seni_budaya_id' => $teater->id, 'siswa_id' => $this->siswaXI->id, 'semester_id' => $this->semGanjil->id, 'status_keanggotaan' => 'aktif']);

        // Mapil KKA for Class X
        $kka = MapelPilihan::create(['tahun_ajaran_id' => $this->ta->id, 'kode' => 'KKA', 'nama' => 'Koding dan Kecerdasan Artifisial', 'tingkats' => ['X'], 'kkm_default' => 75, 'is_active' => true]);
        MapelPilihanAnggota::create(['mapel_pilihan_id' => $kka->id, 'siswa_id' => $this->siswaX->id, 'tahun_ajaran_id' => $this->ta->id, 'status' => 'aktif']);

        $service = app(RaporScoreService::class);
        $recX = $service->getPemerintahAcademicRecords($this->siswaX, $this->semGanjil);
        $this->assertCount(1, $recX->where('mapel_nama', 'Dasar Program Keahlian PPLG'));
        $this->assertNotNull($recX->firstWhere('is_seni', true));
        $this->assertNull($recX->firstWhere('mapel_nama', 'Pembelajaran Berbasis Proyek'));
        $this->assertEquals('B', $recX->firstWhere('is_mapil', true)?->kelompok_kode);

        $groupedX = $service->groupAcademicRecords($recX);
        $this->assertEquals(['A. Muatan Umum', 'B. Muatan Kejuruan', 'C. Muatan Lokal'], $groupedX->keys()->values()->all());

        $recXI = $service->getPemerintahAcademicRecords($this->siswaXI, $this->semGanjil);
        $this->assertNotNull($recXI->firstWhere('is_seni', true));
        $this->assertNull($recXI->firstWhere('mapel_nama', 'Pembelajaran Berbasis Proyek'));
    }

    public function test_attendance_cutoff_respects_titimangsa_and_manual_pembimbing_siswa_renders_in_pdfs(): void
    {
        AbsensiHarian::create(['siswa_id' => $this->siswaX->id, 'rombel_id' => $this->rombelX->id, 'semester_id' => $this->semGanjil->id, 'tanggal' => '2026-07-06', 'status' => StatusAbsensi::SAKIT]);
        AbsensiHarian::create(['siswa_id' => $this->siswaX->id, 'rombel_id' => $this->rombelX->id, 'semester_id' => $this->semGanjil->id, 'tanggal' => '2026-12-20', 'status' => StatusAbsensi::IZIN]);
        AbsensiHarian::create(['siswa_id' => $this->siswaX->id, 'rombel_id' => $this->rombelX->id, 'semester_id' => $this->semGanjil->id, 'tanggal' => '2026-12-25', 'status' => StatusAbsensi::ALPA]);

        $service = app(RaporScoreService::class);
        $rekap = $service->getRekapAbsen($this->siswaX->id, $this->semGanjil->id, null, '2026-12-22');
        $this->assertEquals(1, $rekap['sakit']);
        $this->assertEquals(1, $rekap['izin']);
        $this->assertEquals(0, $rekap['alpa']); // 2026-12-25 excluded!

        $groupedWithEmpty = collect([
            'A. Muatan Umum' => collect([
                (object) [
                    'mapel_nama' => 'Pendidikan Pancasila',
                    'nilai_akhir' => null,
                    'deskripsi_manual' => null,
                    'deskripsi_tertinggi' => '',
                    'deskripsi_terendah' => '',
                ],
            ]),
        ]);

        $pemHtml = view('rapor::pdf.pemerintah-nilai', [
            'studentsData' => [[
                'siswa' => $this->siswaX->load(['rombel.jurusan', 'rayon.pembimbing.pegawai']),
                'semester' => $this->semGanjil->load('tahunAjaran'),
                'sekolah' => School::current(),
                'tanggal' => '2026-12-22',
                'groupedAcademic' => $groupedWithEmpty,
                'ekskuls' => collect(),
                'rekapAbsen' => $rekap,
                'catatan' => '',
                'prestasis' => collect(),
            ]],
        ])->render();
        $this->assertStringContainsString('Pembimbing Siswa', $pemHtml);
        $this->assertStringContainsString('Ustadz Manual, S.Pd.', $pemHtml);
        $this->assertStringContainsString('Nilai belum lengkap', $pemHtml);
        $this->assertStringNotContainsString('Belum ada deskripsi', $pemHtml);

        $wikHtml = view('rapor::pdf.wikrama-nilai', [
            'studentsData' => [[
                'siswa' => $this->siswaX->load(['rombel.jurusan', 'rayon.pembimbing.pegawai']),
                'semester' => $this->semGanjil->load('tahunAjaran'),
                'sekolah' => School::current(),
                'tanggal' => '2026-12-22',
                'periode' => null,
                'periodMeta' => $service->getPeriodMeta('9M2'),
                'groupedAcademic' => collect(),
                'ekskuls' => collect(),
                'rekapAbsen' => $rekap,
                'catatan' => '',
                'prestasis' => collect(),
            ]],
        ])->render();
        $this->assertStringContainsString('Pembimbing Siswa', $wikHtml);
        $this->assertStringContainsString('Ustadz Manual, S.Pd.', $wikHtml);
    }

    public function test_csv_import_preserves_existing_tp_descriptions_and_updates_scores(): void
    {
        $bind = Mapel::create([
            'kode' => 'BIND',
            'nama' => 'Bahasa Indonesia',
            'kelompok' => 'umum',
            'kelompok_mapel_id' => $this->kelA->id,
            'kkm_default' => 75,
            'urutan' => 3,
        ]);
        $sunda = Mapel::create([
            'kode' => 'SUNDA',
            'nama' => 'Bahasa Sunda',
            'kelompok' => 'muatan_lokal',
            'kelompok_mapel_id' => $this->kelC->id,
            'kkm_default' => 75,
            'urutan' => 1,
        ]);

        $pmBind = PenugasanMengajar::create([
            'semester_id' => $this->semGanjil->id,
            'rombel_id' => $this->rombelXI->id,
            'mapel_id' => $bind->id,
            'jp' => 3,
        ]);
        $pmSunda = PenugasanMengajar::create([
            'semester_id' => $this->semGanjil->id,
            'rombel_id' => $this->rombelXI->id,
            'mapel_id' => $sunda->id,
            'jp' => 2,
        ]);

        $tpBind1 = TujuanPembelajaran::create(['penugasan_mengajar_id' => $pmBind->id, 'target_periode' => '9M1', 'alokasi_ah' => 'AH 1', 'urutan' => 1, 'kode' => 'TP 1', 'deskripsi' => 'TP 9M1 BIND asli']);
        $tpBind2 = TujuanPembelajaran::create(['penugasan_mengajar_id' => $pmBind->id, 'target_periode' => '9M2', 'alokasi_ah' => 'AH 3', 'urutan' => 2, 'kode' => 'TP 2', 'deskripsi' => 'TP 9M2 BIND asli']);
        $tpSunda1 = TujuanPembelajaran::create(['penugasan_mengajar_id' => $pmSunda->id, 'target_periode' => '9M1', 'alokasi_ah' => 'AH 1', 'urutan' => 1, 'kode' => 'TP 1', 'deskripsi' => 'TP 9M1 SUNDA 1']);
        TujuanPembelajaran::create(['penugasan_mengajar_id' => $pmSunda->id, 'target_periode' => '9M1', 'alokasi_ah' => 'AH 2', 'urutan' => 2, 'kode' => 'TP 2', 'deskripsi' => 'TP 9M1 SUNDA 2']);
        $tpSunda3 = TujuanPembelajaran::create(['penugasan_mengajar_id' => $pmSunda->id, 'target_periode' => '9M2', 'alokasi_ah' => 'AH 3', 'urutan' => 3, 'kode' => 'TP 3', 'deskripsi' => 'TP 9M2 SUNDA 3']);

        // Build minimal Kelas XI CSV matching ledger header layout
        $cols = array_fill(0, 60, '');
        $r2 = $cols;
        $r3 = $cols;
        $r4 = $cols;
        $r2[0] = 'NO'; $r2[1] = 'NIS'; $r2[2] = 'NAMA'; $r2[3] = 'ROMBEL'; $r2[4] = 'RAYON'; $r2[5] = 'NISN';
        // Block 1: BAHASA INDONESIA at col 7 (idx 6)
        $r2[6] = 'BAHASA INDONESIA';
        $r3[7] = 'ASESMENT FORMATIF'; $r3[12] = 'SUMATIF'; $r3[15] = 'STS';
        $r3[17] = 'ASESMENT FORMATIF'; $r3[22] = 'SUMATIF'; $r3[25] = 'SAS';
        // Block 2: BAHASA SUNDA at col 33 (idx 32)
        $r2[32] = 'BAHASA SUNDA';
        $r3[33] = 'ASESMENT FORMATIF'; $r3[38] = 'SUMATIF'; $r3[41] = 'STS';
        $r3[43] = 'ASESMENT FORMATIF'; $r3[48] = 'SUMATIF'; $r3[51] = 'SAS';

        $sRow = $cols;
        $sRow[0] = '1';
        $sRow[1] = $this->siswaXI->nipd;
        $sRow[2] = $this->siswaXI->nama;
        // BIND: 9M1 fmt=80, ah=82, sts=84 | 9M2 fmt=88, ah=86, sas=91,5
        $sRow[7] = '80'; $sRow[12] = '82'; $sRow[15] = '84';
        $sRow[17] = '88'; $sRow[22] = '86'; $sRow[25] = '91,5';
        // SUNDA: 9M1 fmt1=78 (only 1 filled, but DB has 2 TPs in 9M1!), ah=80, sts=82 | 9M2 fmt1=90, ah=85, sas=88
        $sRow[33] = '78'; $sRow[38] = '80'; $sRow[41] = '82';
        $sRow[43] = '90'; $sRow[48] = '85'; $sRow[51] = '88';

        $tmpCsv = tempnam(sys_get_temp_dir(), 'leger_xi_') . '.csv';
        $fh = fopen($tmpCsv, 'w');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $r2, ',', '"', '');
        fputcsv($fh, $r3, ',', '"', '');
        fputcsv($fh, $r4, ',', '"', '');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $sRow, ',', '"', '');
        fclose($fh);

        try {
            $res = app(LegerSemesterExcelImportService::class)->import($tmpCsv, $this->semGanjil, true, 'XI');
            $this->assertEquals(1, $res['stats']['students_matched']['XI']);
            // Existing TP descriptions must be preserved (never clobbered by placeholder)
            $this->assertEquals('TP 9M1 BIND asli', $tpBind1->fresh()->deskripsi);
            $this->assertEquals('TP 9M2 BIND asli', $tpBind2->fresh()->deskripsi);
            $this->assertEquals('TP 9M1 SUNDA 1', $tpSunda1->fresh()->deskripsi);
            // 9M2 SUNDA score must map to urutan 3 (TP 3), not collide into 9M1 urutan 2!
            $this->assertEquals('TP 9M2 SUNDA 3', $tpSunda3->fresh()->deskripsi);
            $this->assertEquals(90.0, (float) NilaiFormatif::where('siswa_id', $this->siswaXI->id)->where('tujuan_pembelajaran_id', $tpSunda3->id)->value('nilai'));
            $this->assertEquals(91.5, (float) NilaiSumatif::where('siswa_id', $this->siswaXI->id)->where('penugasan_mengajar_id', $pmBind->id)->value('sas'));
        } finally {
            @unlink($tmpCsv);
        }
    }

    public function test_seni_budaya_direct_weights_two_tp_narration_and_missing_sts_handling(): void
    {
        $seni = Mapel::create(['kode' => 'SENI', 'nama' => 'Seni Budaya', 'kelompok' => 'umum', 'kelompok_mapel_id' => $this->kelA->id, 'urutan' => 6]);
        foreach (['X', 'XI'] as $tingkat) {
            StrukturKurikulum::create([
                'tahun_ajaran_id' => $this->ta->id,
                'jurusan_id' => $this->jurusan->id,
                'tingkat' => $tingkat,
                'mapel_id' => $seni->id,
                'jp_ganjil' => 2,
                'jp_genap' => 2,
                'urutan' => 6,
            ]);
        }

        $padus = SeniBudaya::create(['kode' => 'PADUS', 'nama' => 'Paduan Suara', 'kkm' => 75, 'bobot_presensi' => 0, 'bobot_penilaian' => 100, 'is_active' => true]);
        $musik = SeniBudaya::create(['kode' => 'MUSIK', 'nama' => 'Seni Musik', 'kkm' => 75, 'bobot_presensi' => 0, 'bobot_penilaian' => 100, 'is_active' => true]);

        SeniBudayaTp::create(['seni_budaya_id' => $padus->id, 'semester_id' => $this->semGanjil->id, 'kode' => 'TP 1', 'target_asesmen' => 'STS 1', 'urutan' => 1, 'deskripsi' => 'Menerapkan teknik dasar vokal paduan suara.', 'is_active' => true]);
        SeniBudayaTp::create(['seni_budaya_id' => $padus->id, 'semester_id' => $this->semGanjil->id, 'kode' => 'TP 2', 'target_asesmen' => 'SAS', 'urutan' => 2, 'deskripsi' => 'Menyanyikan lagu dengan penghayatan SATB.', 'is_active' => true]);

        // Siswa XI awalnya terdaftar di Seni Musik, CSV membawa Paduan Suara (STS=10, SAS=79)
        SeniBudayaAnggota::create([
            'seni_budaya_id' => $musik->id,
            'siswa_id' => $this->siswaXI->id,
            'semester_id' => $this->semGanjil->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Siswa X tidak punya STS 1, hanya SAS=90 (Affan Dzaky pattern) -> nilai_akhir harus null
        SeniBudayaAnggota::create([
            'seni_budaya_id' => $padus->id,
            'siswa_id' => $this->siswaX->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => null,
            'nilai_akhir_sts_1' => null,
            'sas' => 90,
            'nilai_akhir_sas' => 90,
            'nilai_akhir' => null,
            'status_keanggotaan' => 'aktif',
        ]);

        $cols = array_fill(0, 36, '');
        $r2 = $cols; $r3 = $cols; $r4 = $cols;
        $r2[0] = 'NO'; $r2[1] = 'NIS'; $r2[2] = 'NAMA'; $r2[3] = 'ROMBEL'; $r2[4] = 'RAYON'; $r2[5] = 'NISN';
        $r2[6] = 'SENI BUDAYA';
        $r3[7] = 'ASESMENT FORMATIF'; $r3[12] = 'SUMATIF'; $r3[15] = 'STS';
        $r3[17] = 'ASESMENT FORMATIF'; $r3[22] = 'SUMATIF'; $r3[25] = 'SAS';
        $r2[34] = 'NAMA SENBUD';

        $sRow = $cols;
        $sRow[0] = '1';
        $sRow[1] = $this->siswaXI->nipd;
        $sRow[2] = $this->siswaXI->nama;
        $sRow[7] = '10'; $sRow[15] = '10';
        $sRow[17] = '79'; $sRow[22] = '79'; $sRow[25] = '79';
        $sRow[34] = 'Paduan Suara';

        $tmpCsv = tempnam(sys_get_temp_dir(), 'senbud_xi_') . '.csv';
        $fh = fopen($tmpCsv, 'w');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $r2, ',', '"', '');
        fputcsv($fh, $r3, ',', '"', '');
        fputcsv($fh, $r4, ',', '"', '');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $sRow, ',', '"', '');
        fclose($fh);

        try {
            app(LegerSemesterExcelImportService::class)->import($tmpCsv, $this->semGanjil, true, 'XI', 'senbud');
        } finally {
            @unlink($tmpCsv);
        }

        $angXI = SeniBudayaAnggota::where('siswa_id', $this->siswaXI->id)->firstOrFail();
        $this->assertEquals($padus->id, $angXI->seni_budaya_id);
        $this->assertEquals(10.0, (float) $angXI->nilai_akhir_sts_1);
        $this->assertEquals(79.0, (float) $angXI->nilai_akhir_sas);
        $this->assertEquals(45.0, (float) $angXI->nilai_akhir);

        $raporSvc = app(RaporScoreService::class);
        $recXI = $raporSvc->getPemerintahAcademicRecords($this->siswaXI->fresh('rombel'), $this->semGanjil);
        $seniXI = $recXI->firstWhere('is_seni', true);
        $this->assertNotNull($seniXI);
        $this->assertEquals('Seni Budaya: Paduan Suara', $seniXI->mapel_nama);
        $this->assertEquals(45.0, $seniXI->nilai_akhir);
        $this->assertStringContainsString('Cukup menguasai dalam menyanyikan lagu dengan penghayatan SATB.', $seniXI->deskripsi_tertinggi);
        $this->assertStringContainsString('Perlu bimbingan dalam menerapkan teknik dasar vokal paduan suara.', $seniXI->deskripsi_terendah);

        $recX = $raporSvc->getPemerintahAcademicRecords($this->siswaX->fresh('rombel'), $this->semGanjil);
        $seniX = $recX->firstWhere('is_seni', true);
        $this->assertNotNull($seniX);
        $this->assertNull($seniX->nilai_akhir);
        $this->assertEquals('Belum Lengkap', $seniX->predikat);
    }

    public function test_import_ledger_csv_skip_mapil_sync_upd_and_repairs_shifted_row(): void
    {
        $bind = Mapel::create([
            'kode' => 'BIND',
            'nama' => 'Bahasa Indonesia',
            'kelompok' => 'umum',
            'kelompok_mapel_id' => $this->kelA->id,
            'kkm_default' => 75,
            'urutan' => 1,
        ]);
        PenugasanMengajar::create([
            'semester_id' => $this->semGanjil->id,
            'rombel_id' => $this->rombelX->id,
            'mapel_id' => $bind->id,
            'jp' => 4,
        ]);

        $kka = MapelPilihan::create([
            'tahun_ajaran_id' => $this->ta->id,
            'kode' => 'KKA',
            'nama' => 'Koding dan Kecerdasan Artifisial',
            'tingkats' => ['X'],
            'kkm_default' => 75,
            'jp' => 2,
            'is_active' => true,
        ]);
        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $kka->id,
            'siswa_id' => $this->siswaX->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);
        NilaiMapelPilihanSumatif::create([
            'mapel_pilihan_id' => $kka->id,
            'siswa_id' => $this->siswaX->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 92,
            'sas' => 94,
        ]);
        NilaiMapelPilihanAkhir::create([
            'mapel_pilihan_id' => $kka->id,
            'siswa_id' => $this->siswaX->id,
            'semester_id' => $this->semGanjil->id,
            'nilai_akhir' => 91,
            'predikat' => 'A',
            'status' => 'draft',
        ]);

        $pramuka = Ekstrakurikuler::create(['nama' => 'Pramuka (Wajib)', 'is_active' => true, 'is_wajib' => true]);
        $paskibra = Ekstrakurikuler::create(['nama' => 'Paskibra', 'is_active' => true]);
        $panahan = Ekstrakurikuler::create(['nama' => 'Panahan', 'is_active' => true]);

        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $paskibra->id,
            'siswa_id' => $this->siswaX->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 'Baik',
            'status_keanggotaan' => 'aktif',
        ]);

        $siswaX2 = Siswa::create([
            'nama' => 'Jumartiani',
            'nipd' => '12601206',
            'nisn' => '0109000002',
            'rombel_id' => $this->rombelX->id,
            'rayon_id' => $this->rayonManual->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $cols = array_fill(0, 130, '');
        $r2 = $cols; $r3 = $cols; $r4 = $cols;
        $r2[0] = 'NO'; $r2[1] = 'NIS'; $r2[2] = 'NAMA'; $r2[3] = 'ROMBEL'; $r2[4] = 'RAYON'; $r2[5] = 'NISN';
        $r2[6] = 'BAHASA INDONESIA';
        $r3[7] = 'ASESMENT FORMATIF'; $r3[12] = 'SUMATIF'; $r3[15] = 'STS';
        $r3[17] = 'ASESMENT FORMATIF'; $r3[22] = 'SUMATIF'; $r3[25] = 'SAS';

        $r2[36] = 'KKA';
        $r3[37] = 'ASESMENT FORMATIF'; $r3[42] = 'SUMATIF'; $r3[45] = 'STS';
        $r3[47] = 'ASESMENT FORMATIF'; $r3[52] = 'SUMATIF'; $r3[55] = 'SAS';

        $r2[120] = 'PRAMUKA';
        $r2[121] = 'UPD 1';
        $r2[122] = 'NILAI 1 (STS)';
        $r2[123] = 'NILAI 1 (SAS)';
        $r2[124] = 'UPD 2';
        $r2[125] = 'NILAI 2 (STS)';
        $r2[126] = 'NILAI 2 (SAS)';

        $row1 = $cols;
        $row1[0] = '1'; $row1[1] = $this->siswaX->nipd; $row1[2] = $this->siswaX->nama;
        $row1[7] = '80'; $row1[15] = '78';
        $row1[17] = '85'; $row1[25] = '87';
        $row1[45] = '10'; $row1[55] = '20';
        $row1[120] = 'Baik';
        $row1[121] = 'Paskibra'; $row1[122] = 'Baik Sekali';
        $row1[124] = 'Panahan'; $row1[125] = 'Sangat Baik';

        // Baris 2: sisipkan 1 sel duplikat '75' di index 115 (131 kolom -> harus diluruskan jadi 130 kolom)
        $row2 = $cols;
        $row2[0] = '2'; $row2[1] = $siswaX2->nipd; $row2[2] = $siswaX2->nama;
        $row2[7] = '82'; $row2[15] = '80';
        $row2[17] = '84'; $row2[25] = '86';
        $row2[114] = '75';
        $row2[120] = 'Sangat Baik';
        $row2[121] = 'kejauhan'; $row2[122] = 'Baik';
        $row2Shifted = array_merge(array_slice($row2, 0, 115), ['75'], array_slice($row2, 115));

        $tmpCsv = tempnam(sys_get_temp_dir(), 'v4_x_') . '.csv';
        $fh = fopen($tmpCsv, 'w');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $r2, ',', '"', '');
        fputcsv($fh, $r3, ',', '"', '');
        fputcsv($fh, $r4, ',', '"', '');
        fputcsv($fh, $cols, ',', '"', '');
        fputcsv($fh, $row1, ',', '"', '');
        fputcsv($fh, $row2Shifted, ',', '"', '');
        fclose($fh);

        try {
            $res = app(LegerSemesterExcelImportService::class)->import($tmpCsv, $this->semGanjil, true, 'X', null, true, true);
        } finally {
            @unlink($tmpCsv);
        }

        // KKA tetap terjaga (--skip-mapil)
        $kkaSum = NilaiMapelPilihanSumatif::where('mapel_pilihan_id', $kka->id)->where('siswa_id', $this->siswaX->id)->firstOrFail();
        $kkaNa = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $kka->id)->where('siswa_id', $this->siswaX->id)->firstOrFail();
        $this->assertEquals(92.0, (float) $kkaSum->sts_1);
        $this->assertEquals(94.0, (float) $kkaSum->sas);
        $this->assertEquals(91.0, (float) $kkaNa->nilai_akhir);

        // UPD & Pramuka terdaftar & terisi STS + SAS (--sync-upd), ekskul tidak dikenal diabaikan
        $paskibAng = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $paskibra->id)->where('siswa_id', $this->siswaX->id)->firstOrFail();
        $this->assertEquals(88.0, (float) $paskibAng->sts_1);
        $this->assertEquals(88.0, (float) $paskibAng->sas);
        $this->assertEquals('Baik Sekali', $paskibAng->nilai_huruf);
        $this->assertEquals('Baik Sekali', $paskibAng->evaluations['SAS']['nilai_huruf'] ?? null);
        $this->assertEquals('Baik Sekali', $paskibAng->evaluations['STS 1']['nilai_huruf'] ?? null);

        $panahanAng = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $panahan->id)->where('siswa_id', $this->siswaX->id)->firstOrFail();
        $this->assertEquals(95.0, (float) $panahanAng->sts_1);
        $this->assertEquals(95.0, (float) $panahanAng->sas);
        $this->assertEquals('Sangat Baik', $panahanAng->nilai_huruf);

        $pramuka2 = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $pramuka->id)->where('siswa_id', $siswaX2->id)->firstOrFail();
        $this->assertEquals(95.0, (float) $pramuka2->sas);
        $this->assertEquals('Sangat Baik', $pramuka2->nilai_huruf);
        $this->assertDatabaseMissing('ekstrakurikulers', ['nama' => 'kejauhan']);

        $anomaliesText = implode("\n", $res['anomalies']);
        $this->assertStringContainsString('diluruskan dari 131 menjadi 130 kolom', $anomaliesText);
        $this->assertStringContainsString("Ekskul tidak dikenal 'kejauhan'", $anomaliesText);
    }
}
