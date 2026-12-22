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
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiHarian;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Models\TujuanPembelajaran;
use App\Modules\Penilaian\Services\LegerSemesterExcelImportService;
use App\Modules\Rapor\Services\RaporScoreService;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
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
        // XI has DPKR & SUNDA & PBP, NO SENI
        foreach ([$dpkr, $pbp, $sunda] as $m) {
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
        $teater = SeniBudaya::create(['kode' => 'TEATER', 'nama' => 'Teater', 'kkm' => 75, 'bobot_presensi' => 30, 'bobot_penilaian' => 70, 'is_active' => true]);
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
        $this->assertNull($recXI->firstWhere('is_seni', true));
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
}
