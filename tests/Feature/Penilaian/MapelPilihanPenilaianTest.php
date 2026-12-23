<?php

namespace Tests\Feature\Penilaian;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Livewire\MapelPilihanPenilaianIndex;
use App\Modules\Penilaian\Livewire\MapelPilihanPenilaianInput;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use App\Modules\Penilaian\Services\MapelPilihanExcelService;
use App\Modules\Penilaian\Services\MapelPilihanScoreService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MapelPilihanPenilaianTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guruUser;
    protected Pegawai $guru;
    protected TahunAjaran $ta;
    protected Semester $semGanjil;
    protected Semester $semGenap;
    protected MapelPilihan $mapil;
    protected Siswa $siswa1;
    protected Siswa $siswa2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);

        $this->admin = User::factory()->create([
            'username' => 'admin_penilaian',
            'must_change_password' => false,
        ]);
        $this->admin->assignRole(User::SUPER_ADMIN_ROLE);

        $this->ta = TahunAjaran::create([
            'tahun' => '2026/2027',
            'nama' => '2026/2027',
            'is_active' => true,
        ]);

        $this->semGanjil = Semester::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester' => 'ganjil',
            'nama' => 'Ganjil',
            'is_active' => true,
        ]);

        $this->semGenap = Semester::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester' => 'genap',
            'nama' => 'Genap',
            'is_active' => false,
        ]);

        $this->guru = Pegawai::create([
            'nama_lengkap' => 'Bambang Guru Mapil',
            'nik' => '1122334455667788',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'gty',
            'is_active' => true,
        ]);

        $jurusan = Jurusan::create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
        ]);

        $rombel = Rombel::create([
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $jurusan->id,
            'tingkat' => 'XI',
            'nama' => 'XI RPL 1',
            'is_active' => true,
        ]);

        $this->siswa1 = Siswa::create([
            'rombel_id' => $rombel->id,
            'nisn' => '1112223334',
            'nama' => 'Ahmad Fajar',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->siswa2 = Siswa::create([
            'rombel_id' => $rombel->id,
            'nisn' => '1112223335',
            'nama' => 'Dini Lestari',
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->mapil = MapelPilihan::create([
            'tahun_ajaran_id' => $this->ta->id,
            'kode' => 'MP-MOB',
            'nama' => 'Pemrograman Aplikasi Mobile',
            'tingkats' => ['XI'],
            'kkm_default' => 75,
            'jp' => 4,
            'guru_id' => $this->guru->id,
            'is_active' => true,
        ]);

        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);

        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa2->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);
    }

    public function test_can_view_mapil_penilaian_dashboard_and_input(): void
    {
        Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianIndex::class)
            ->assertOk()
            ->assertSee('Pemrograman Aplikasi Mobile')
            ->assertSee('KKM 75');

        Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
            ->assertOk()
            ->assertSee('Ahmad Fajar')
            ->assertSee('Dini Lestari');
    }

    public function test_can_create_edit_and_delete_tp_mapil(): void
    {
        $comp = Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
            ->set('activeTab', 'tp')
            ->set('tp_semester_id', $this->semGanjil->id)
            ->set('tp_kode', 'TP 1')
            ->set('tp_lingkup_materi', 'Pengenalan Flutter')
            ->set('tp_deskripsi', 'memahami arsitektur dasar widget Flutter')
            ->set('tp_alokasi_ah', 'AH 1')
            ->set('tp_target_periode', '9M1')
            ->set('tp_urutan', 1)
            ->call('saveTp')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('mapel_pilihan_tps', [
            'mapel_pilihan_id' => $this->mapil->id,
            'kode_tp' => 'TP 1',
            'kode_ah' => 'AH 1',
        ]);

        $tp = MapelPilihanTp::where('mapel_pilihan_id', $this->mapil->id)->first();

        // Edit TP
        $comp->call('editTp', $tp->id)
            ->set('tp_deskripsi', 'memahami widget Flutter dan state management')
            ->call('saveTp')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('mapel_pilihan_tps', [
            'id' => $tp->id,
            'deskripsi_tp' => 'memahami widget Flutter dan state management',
        ]);

        // Delete TP
        $comp->call('deleteTp', $tp->id);
        $this->assertDatabaseMissing('mapel_pilihan_tps', ['id' => $tp->id]);
    }

    public function test_strict_kkm_and_empty_scores_produce_null_na_and_proper_status(): void
    {
        // Setup 2 TPs for 9M1 (AH 1 & AH 2)
        MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'deskripsi_tp' => 'merancang antarmuka UI mobile',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);

        MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'deskripsi_tp' => 'menerapkan navigasi multi-halaman',
            'kode_ah' => 'AH 2',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        // Siswa 1: AH 1 diisi, tapi AH 2 dan STS kosong -> Status BELUM LENGKAP, NA null
        // Siswa 2: AH 1 & 2 diisi >= KKM, tapi STS di bawah KKM (65 < 75) -> Status BELUM KOMPETEN, NA null
        Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
            ->set('ahData.' . $this->siswa1->id . '.AH 1', 85)
            ->set('ahData.' . $this->siswa1->id . '.AH 2', null) // empty
            ->set('sumatifDataGanjil.' . $this->siswa1->id . '.sts', null) // empty
            ->set('ahData.' . $this->siswa2->id . '.AH 1', 80)
            ->set('ahData.' . $this->siswa2->id . '.AH 2', 85)
            ->set('sumatifDataGanjil.' . $this->siswa2->id . '.sts', 65) // below KKM!
            ->call('saveNilai')
            ->assertHasNoErrors();

        // Verifikasi Nilai Akhir Siswa 1
        $na1 = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa1->id)
            ->where('semester_id', $this->semGanjil->id)
            ->first();

        $this->assertNotNull($na1);
        $block9M1_1 = $na1->data_9m['9M1'];
        $this->assertEquals('belum_lengkap', $block9M1_1['status']);
        $this->assertNull($block9M1_1['nilai_akhir']);
        $this->assertStringContainsString('Segera selesaikan nilai', $block9M1_1['deskripsi_tertinggi']);

        // Verifikasi Nilai Akhir Siswa 2 (Di bawah KKM)
        $na2 = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa2->id)
            ->where('semester_id', $this->semGanjil->id)
            ->first();

        $this->assertNotNull($na2);
        $block9M1_2 = $na2->data_9m['9M1'];
        $this->assertEquals('belum_kompeten', $block9M1_2['status']);
        $this->assertNull($block9M1_2['nilai_akhir']);
        $this->assertStringContainsString('Nilai belum kompeten', $block9M1_2['deskripsi_tertinggi']);
    }

    public function test_complete_and_competent_scores_generate_final_grade_and_kurikulum_merdeka_narration(): void
    {
        // Setup TPs for 9M1
        MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'deskripsi_tp' => 'merancang antarmuka UI mobile',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);

        MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'deskripsi_tp' => 'menerapkan navigasi multi-halaman',
            'kode_ah' => 'AH 2',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        // Siswa 1 mendapatkan nilai lengkap dan tuntas:
        // AH 1: 90 (Sangat Baik), AH 2: 78 (Baik), STS: 86
        Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
            ->set('ahData.' . $this->siswa1->id . '.AH 1', 90)
            ->set('ahData.' . $this->siswa1->id . '.AH 2', 78)
            ->set('sumatifDataGanjil.' . $this->siswa1->id . '.sts', 86)
            ->call('saveNilai')
            ->assertHasNoErrors();

        $na = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa1->id)
            ->where('semester_id', $this->semGanjil->id)
            ->first();

        $this->assertNotNull($na);
        $block = $na->data_9m['9M1'];
        $this->assertEquals('kompeten', $block['status']);

        // Rata formatif = (90 + 78) / 2 = 84. STS = 86. NH default = 100.
        // NA = (84 * 0.5) + (86 * 0.3) + (100 * 0.2) = 42 + 25.8 + 20 = 87.80
        $this->assertEquals(87.80, $block['nilai_akhir']);

        // Narasi Kurikulum Merdeka 2 baris
        $this->assertNotEmpty($block['deskripsi_tertinggi']);
        $this->assertNotEmpty($block['deskripsi_terendah']);
        $this->assertStringContainsString('merancang antarmuka UI mobile', $block['deskripsi_tertinggi']);
        $this->assertStringContainsString('menerapkan navigasi multi-halaman', $block['deskripsi_terendah']);
    }

    public function test_can_override_manual_description_for_9m(): void
    {
        $comp = Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id]);

        $comp->call('openModalDeskripsi9M', $this->siswa1->id, '9M1')
            ->set('tempDeskripsiManual9M', 'Sangat aktif dan berbakat dalam pembuatan mockup antarmuka mobile.')
            ->call('saveDeskripsi9M')
            ->assertHasNoErrors();

        $na = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa1->id)
            ->first();

        $this->assertNotNull($na);
        $this->assertEquals(
            'Sangat aktif dan berbakat dalam pembuatan mockup antarmuka mobile.',
            $na->data_9m['9M1']['deskripsi_manual']
        );
    }

    public function test_export_template_mapil_dinamis_sesuai_tp_nh_sumatif_dan_prefill_nilai_eksisting(): void
    {
        $tp1 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'lingkup_materi' => 'UI Mobile',
            'deskripsi_tp' => 'merancang antarmuka UI mobile',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);

        $tp2 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'deskripsi_tp' => 'menerapkan navigasi multi-halaman',
            'kode_ah' => 'AH 2',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        $tp3 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGenap->id,
            'kode_tp' => 'TP 3',
            'deskripsi_tp' => 'integrasi REST API mobile',
            'kode_ah' => 'AH 5',
            'target_periode' => '9M3',
            'urutan' => 3,
        ]);

        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 1',
            'nilai' => 88,
        ]);
        NilaiMapelPilihanHarian::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'target_periode' => '9M1',
            'nilai' => 95,
        ]);
        NilaiMapelPilihanSumatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 84,
        ]);

        $excelService = app(MapelPilihanExcelService::class);
        $siswas = collect([$this->siswa1, $this->siswa2]);
        $allTps = collect([$tp1, $tp2, $tp3]);

        $cols9M1 = $excelService->getColumnsByScope($allTps, 'periode_aktif', '9M1', $this->semGenap->id);
        $this->assertEquals(['TP 1', 'TP 2', 'NH 9M1', 'STS 1'], $cols9M1);

        $spreadsheet = $excelService->buildSpreadsheet(
            $this->mapil,
            $siswas,
            $allTps,
            $cols9M1,
            [$this->siswa1->id => [$tp1->id => 88]],
            [$this->siswa1->id => ['9M1' => 95]],
            [$this->siswa1->id => ['9M1' => 84]],
            $this->semGenap->id
        );
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('No', $sheet->getCell('A5')->getValue());
        $this->assertEquals('NISN', $sheet->getCell('B5')->getValue());
        $this->assertEquals('Nama Siswa', $sheet->getCell('C5')->getValue());
        $this->assertEquals('Rombel', $sheet->getCell('D5')->getValue());
        $this->assertEquals('TP 1', $sheet->getCell('E5')->getValue());
        $this->assertEquals('TP 2', $sheet->getCell('F5')->getValue());
        $this->assertEquals('NH 9M1', $sheet->getCell('G5')->getValue());
        $this->assertEquals('STS 1', $sheet->getCell('H5')->getValue());

        $this->assertStringContainsString('merancang antarmuka UI mobile', $sheet->getComment('E5')->getText()->getPlainText());
        $this->assertStringContainsString('Nilai Harian', $sheet->getComment('G5')->getText()->getPlainText());
        $this->assertStringContainsString('Sumatif Tengah Semester 1', $sheet->getComment('H5')->getText()->getPlainText());

        // NISN string dan pre-filled untuk siswa1, kosong untuk siswa2
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B6')->getDataType());
        $this->assertSame('1112223334', $sheet->getCell('B6')->getValue());
        $this->assertEquals(88, $sheet->getCell('E6')->getValue());
        $this->assertSame('', $sheet->getCell('F6')->getValue());
        $this->assertEquals(95, $sheet->getCell('G6')->getValue());
        $this->assertEquals(84, $sheet->getCell('H6')->getValue());
        $this->assertSame('', $sheet->getCell('E7')->getValue());

        // Uji disambiguasi jika kode_tp sama lintas periode
        $tpDupGenap = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGenap->id,
            'kode_tp' => 'TP 1',
            'deskripsi_tp' => 'publish aplikasi ke store',
            'kode_ah' => 'AH 6',
            'target_periode' => '9M4',
            'urutan' => 4,
        ]);
        $colsAll = $excelService->getColumnsByScope(collect([$tp1, $tp2, $tp3, $tpDupGenap]), 'semua', null, $this->semGenap->id);
        $this->assertContains('TP 1 (9M1)', $colsAll);
        $this->assertContains('TP 1 (9M4)', $colsAll);

        // Uji flow modal Livewire: openImportModal -> setImportPreset -> exportTemplate
        Livewire::actingAs($this->admin)
            ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
            ->call('openImportModal')
            ->assertSet('showImportModal', true)
            ->assertSet('importStep', 'select')
            ->call('setImportPreset', 'semua')
            ->call('exportTemplate')
            ->assertHasNoErrors()
            ->assertFileDownloaded();
    }

    public function test_import_excel_format_baru_dengan_pratinjau_menimpa_nilai_lama_dan_abaikan_sel_kosong(): void
    {
        $tp1 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'deskripsi_tp' => 'merancang antarmuka UI mobile',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);
        $tp2 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'deskripsi_tp' => 'menerapkan navigasi multi-halaman',
            'kode_ah' => 'AH 2',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        // Nilai awal siswa1
        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 1',
            'nilai' => 70,
        ]);
        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp2->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 2',
            'nilai' => 80,
        ]);
        NilaiMapelPilihanHarian::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'target_periode' => '9M1',
            'nilai' => 90,
        ]);
        NilaiMapelPilihanSumatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 85,
            'sas' => 89,
        ]);

        $filePath = $this->createTemporaryExcelFile(
            ['No', 'NISN', 'Nama Siswa', 'Rombel', 'TP 1', 'TP 2', 'NH 9M1', 'STS 1'],
            [
                ['1', '1112223334', 'Ahmad Fajar', 'XI RPL 1', '92', '', '96', ''],
                ['2', '1112223335', 'Dini Lestari', 'XI RPL 1', '84', '120', '100', '88'],
                ['3', '9999999999', 'Bukan Anggota', 'XI RPL 1', '75', '75', '90', '80'],
            ]
        );

        try {
            $uploadedFile = UploadedFile::fake()->createWithContent('import_mapil.xlsx', file_get_contents($filePath));

            Livewire::actingAs($this->admin)
                ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
                ->call('openImportModal')
                ->set('importFile', $uploadedFile)
                ->call('uploadAndPreview')
                ->assertSet('importStep', 'preview')
                ->assertSet('importPreviewData.valid_count', 2)
                ->assertSet('importPreviewData.error_count', 1)
                ->assertSet('importPreviewData.warning_count', 1)
                ->assertSee('Pratinjau Data Nilai')
                ->call('executeImport')
                ->assertHasNoErrors()
                ->assertSet('showImportModal', false)
                ->assertSee('Berhasil mengimpor nilai untuk 2 siswa');
        } finally {
            @unlink($filePath);
        }

        // siswa1: TP 1 & NH 9M1 tertimpa, TP 2 & STS 1 & SAS terjaga karena sel kosong
        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'nilai' => 92,
        ]);
        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp2->id,
            'nilai' => 80,
        ]);
        $this->assertDatabaseHas('nilai_mapil_harians', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'target_periode' => '9M1',
            'nilai' => 96,
        ]);
        $this->assertDatabaseHas('nilai_mapil_sumatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 85,
            'sas' => 89,
        ]);

        // siswa2: TP 1, NH 9M1, STS 1 tersimpan; TP 2 (120) dilewati karena di luar 0-100
        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa2->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'nilai' => 84,
        ]);
        $this->assertDatabaseMissing('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa2->id,
            'mapel_pilihan_tp_id' => $tp2->id,
        ]);

        // Rekap akhir siswa1 terhitung ulang: formatif=(92+80)/2=86, STS=85, NH=96 -> 86*0.5 + 85*0.3 + 96*0.2 = 87.70
        $na1 = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa1->id)
            ->where('semester_id', $this->semGanjil->id)
            ->first();
        $this->assertNotNull($na1);
        $this->assertEquals(87.70, $na1->data_9m['9M1']['nilai_akhir']);
    }

    public function test_import_excel_tetap_kompatibel_dengan_format_legacy_ah(): void
    {
        $tp1 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'deskripsi_tp' => 'merancang antarmuka UI mobile',
            'kode_ah' => 'AH 1',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);
        $tp2 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'deskripsi_tp' => 'menerapkan navigasi multi-halaman',
            'kode_ah' => 'AH 2',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 1',
            'nilai' => 65,
        ]);

        $filePath = $this->createTemporaryExcelFile(
            ['No', 'NISN', 'Nama Siswa', 'Rombel', 'AH 1', 'AH 2', 'STS 1'],
            [
                ['1', '1112223334', 'Ahmad Fajar', 'XI RPL 1', '90', '80', '86'],
            ]
        );

        try {
            $uploadedFile = UploadedFile::fake()->createWithContent('legacy_mapil.xlsx', file_get_contents($filePath));

            Livewire::actingAs($this->admin)
                ->test(MapelPilihanPenilaianInput::class, ['id' => $this->mapil->id])
                ->call('openImportModal')
                ->set('importFile', $uploadedFile)
                ->call('uploadAndPreview')
                ->assertSet('importStep', 'preview')
                ->assertSet('importPreviewData.valid_count', 1)
                ->call('executeImport')
                ->assertHasNoErrors();
        } finally {
            @unlink($filePath);
        }

        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp1->id,
            'nilai' => 90,
        ]);
        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tp2->id,
            'nilai' => 80,
        ]);
        $this->assertDatabaseHas('nilai_mapil_sumatifs', [
            'mapel_pilihan_id' => $this->mapil->id,
            'siswa_id' => $this->siswa1->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 86,
        ]);

        $na = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $this->mapil->id)
            ->where('siswa_id', $this->siswa1->id)
            ->where('semester_id', $this->semGanjil->id)
            ->first();
        $this->assertNotNull($na);
        $this->assertEquals(88.30, $na->data_9m['9M1']['nilai_akhir']);
    }

    public function test_sync_and_complete_xi_mapel_pilihan_adds_four_tps_and_completes_scores_in_75_80_range(): void
    {
        $bkrPmn = MapelPilihan::create([
            'tahun_ajaran_id' => $this->ta->id,
            'kode' => 'BKR-PMN',
            'nama' => 'Kelas Bekerja Pemasaran',
            'tingkats' => ['XI'],
            'kkm_default' => 75,
            'jp' => 2,
            'guru_id' => $this->guru->id,
            'is_active' => true,
        ]);

        $bkrPplg = MapelPilihan::create([
            'tahun_ajaran_id' => $this->ta->id,
            'kode' => 'BKR-PPLG',
            'nama' => 'Kelas Bekerja PPLG',
            'tingkats' => ['XI'],
            'kkm_default' => 75,
            'jp' => 2,
            'guru_id' => $this->guru->id,
            'is_active' => true,
        ]);

        $tpPmn1 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 1',
            'kode_ah' => 'AH 1',
            'deskripsi_tp' => 'TP 1 Pemasaran lama.',
            'target_periode' => '9M1',
            'urutan' => 1,
        ]);
        $tpPmn2 = MapelPilihanTp::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'semester_id' => $this->semGanjil->id,
            'kode_tp' => 'TP 2',
            'kode_ah' => 'AH 2',
            'deskripsi_tp' => 'TP 2 Pemasaran lama.',
            'target_periode' => '9M1',
            'urutan' => 2,
        ]);

        foreach ([1 => '9M1', 2 => '9M1', 3 => '9M2', 4 => '9M2'] as $u => $per) {
            MapelPilihanTp::create([
                'mapel_pilihan_id' => $bkrPplg->id,
                'semester_id' => $this->semGanjil->id,
                'kode_tp' => "TP {$u}",
                'kode_ah' => "AH {$u}",
                'deskripsi_tp' => "TP {$u} PPLG.",
                'target_periode' => $per,
                'urutan' => $u,
            ]);
        }

        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'siswa_id' => $this->siswa1->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);
        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $bkrPplg->id,
            'siswa_id' => $this->siswa2->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);

        $siswaPindah = Siswa::create([
            'rombel_id' => $this->siswa1->rombel_id,
            'nisn' => '9998887776',
            'nis' => '12509999',
            'nama' => 'Siswa Pindah PPLG',
            'jenis_kelamin' => 'L',
            'status' => 'pindah',
        ]);
        MapelPilihanAnggota::create([
            'mapel_pilihan_id' => $bkrPplg->id,
            'siswa_id' => $siswaPindah->id,
            'tahun_ajaran_id' => $this->ta->id,
            'status' => 'aktif',
        ]);

        // siswa1 di BKR-PMN punya TP1=85 (>=75) dan TP2=60 (<75), tanpa 9M2
        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tpPmn1->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 1',
            'nilai' => 85,
        ]);
        NilaiMapelPilihanFormatif::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tpPmn2->id,
            'semester_id' => $this->semGanjil->id,
            'kode_ah' => 'AH 2',
            'nilai' => 60,
        ]);
        NilaiMapelPilihanHarian::create([
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_id' => $bkrPmn->id,
            'target_periode' => '9M1',
            'nilai' => 85,
        ]);
        NilaiMapelPilihanSumatif::create([
            'mapel_pilihan_id' => $bkrPmn->id,
            'siswa_id' => $this->siswa1->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 84,
            'sas' => null,
        ]);

        // siswa2 di BKR-PPLG punya nilai di bawah KKM (<75) pada TP4, NH 9M2, SAS
        $pplgTps = MapelPilihanTp::where('mapel_pilihan_id', $bkrPplg->id)->orderBy('urutan')->get()->keyBy('urutan');
        foreach ([1 => 80, 2 => 75, 3 => 70, 4 => 50] as $u => $val) {
            NilaiMapelPilihanFormatif::create([
                'mapel_pilihan_id' => $bkrPplg->id,
                'siswa_id' => $this->siswa2->id,
                'mapel_pilihan_tp_id' => $pplgTps[$u]->id,
                'semester_id' => $this->semGanjil->id,
                'kode_ah' => "AH {$u}",
                'nilai' => $val,
            ]);
        }
        NilaiMapelPilihanHarian::create([
            'siswa_id' => $this->siswa2->id,
            'mapel_pilihan_id' => $bkrPplg->id,
            'target_periode' => '9M1',
            'nilai' => 80,
        ]);
        NilaiMapelPilihanHarian::create([
            'siswa_id' => $this->siswa2->id,
            'mapel_pilihan_id' => $bkrPplg->id,
            'target_periode' => '9M2',
            'nilai' => 60,
        ]);
        NilaiMapelPilihanSumatif::create([
            'mapel_pilihan_id' => $bkrPplg->id,
            'siswa_id' => $this->siswa2->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 80,
            'sas' => 60,
        ]);

        $svc = app(MapelPilihanScoreService::class);
        $firstRun = $svc->syncAndCompleteSemester1($this->semGanjil, ['BKR-PMN', 'BKR-PPLG']);

        $this->assertEquals(2, $firstRun['BKR-PMN']['tp_added']);
        $this->assertEquals(1, $firstRun['BKR-PMN']['students_updated']);
        $this->assertEquals(0, $firstRun['BKR-PPLG']['tp_added']);
        $this->assertEquals(1, $firstRun['BKR-PPLG']['students_updated']);

        $pmnTps = MapelPilihanTp::where('mapel_pilihan_id', $bkrPmn->id)->orderBy('urutan')->get();
        $this->assertCount(4, $pmnTps);
        $this->assertEquals('TP 1 Pemasaran lama.', $pmnTps[0]->deskripsi_tp);
        $this->assertEquals('TP 2 Pemasaran lama.', $pmnTps[1]->deskripsi_tp);

        // TP1=85 tetap utuh, TP2 (<75) terangkat ke 75..76
        $this->assertDatabaseHas('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $bkrPmn->id,
            'siswa_id' => $this->siswa1->id,
            'mapel_pilihan_tp_id' => $tpPmn1->id,
            'nilai' => 85,
        ]);

        $naPmn = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $bkrPmn->id)
            ->where('siswa_id', $this->siswa1->id)
            ->first();
        $naPplg = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $bkrPplg->id)
            ->where('siswa_id', $this->siswa2->id)
            ->first();

        $this->assertEquals('kompeten', $naPmn->status);
        $this->assertGreaterThanOrEqual(75.0, (float) $naPmn->nilai_akhir);
        $this->assertLessThanOrEqual(80.0, (float) $naPmn->nilai_akhir);

        $this->assertEquals('kompeten', $naPplg->status);
        $this->assertGreaterThanOrEqual(75.0, (float) $naPplg->nilai_akhir);
        $this->assertLessThanOrEqual(80.0, (float) $naPplg->nilai_akhir);

        // Siswa pindah tidak dibuatkan nilai formatif/sumatif
        $this->assertDatabaseMissing('nilai_mapil_formatifs', [
            'mapel_pilihan_id' => $bkrPplg->id,
            'siswa_id' => $siswaPindah->id,
        ]);

        // Eksekusi ulang idempoten
        $secondRun = $svc->syncAndCompleteSemester1($this->semGanjil, ['BKR-PMN', 'BKR-PPLG']);
        $this->assertEquals(0, $secondRun['BKR-PMN']['tp_added']);
        $this->assertEquals(0, $secondRun['BKR-PMN']['students_updated']);
        $this->assertEquals(0, $secondRun['BKR-PPLG']['students_updated']);
    }

    private function createTemporaryExcelFile(array $headers, array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $colIdx = 1;
        foreach ($headers as $h) {
            $sheet->setCellValue([$colIdx++, 5], $h);
        }

        $rowIdx = 6;
        foreach ($rows as $rowData) {
            $colIdx = 1;
            foreach ($rowData as $val) {
                $sheet->setCellValueExplicit([$colIdx++, $rowIdx], (string) $val, DataType::TYPE_STRING);
            }
            $rowIdx++;
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'mapil_test_');
        $filePath = $tmpBase . '.xlsx';
        @unlink($tmpBase);

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return $filePath;
    }
}
