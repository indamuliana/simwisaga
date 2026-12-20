<?php

namespace Tests\Feature\Ekstrakurikuler;

use App\Models\User;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Ekstrakurikuler\Livewire\EkstrakurikulerDashboard;
use App\Modules\Ekstrakurikuler\Livewire\EkstrakurikulerAnggotaIndex;
use App\Modules\Ekstrakurikuler\Livewire\EkstrakurikulerPresensi;
use App\Modules\Ekstrakurikuler\Livewire\EkstrakurikulerPenilaian;
use App\Modules\Ekstrakurikuler\Livewire\EkstrakurikulerRekap;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Ekstrakurikuler\Models\EkskulPresensi;
use App\Modules\Ekstrakurikuler\Models\EkskulPresensiDetail;
use App\Modules\Ekstrakurikuler\Services\EkstrakurikulerService;
use App\Modules\Ekstrakurikuler\Services\EkskulExcelService;
use App\Modules\Ekstrakurikuler\Services\UpdSenbudMasterImportService;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use Database\Seeders\AkademikInitialSeeder;
use Database\Seeders\ProgramInitialSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EkstrakurikulerTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $instrukturUser;
    protected TahunAjaran $ta;
    protected Semester $semester;
    protected Rombel $rombelX;
    protected Rombel $rombelXI;
    protected Siswa $siswaX1;
    protected Siswa $siswaX2;
    protected Siswa $siswaXI;
    protected Ekstrakurikuler $pramuka;
    protected Ekstrakurikuler $futsal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(AkademikInitialSeeder::class);
        $this->seed(ProgramInitialSeeder::class);

        $this->admin = User::factory()->create([
            'username' => 'admin_ekskul_test',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole('Super Admin');

        $this->instrukturUser = User::factory()->create([
            'name' => 'Kak Pelatih Futsal',
            'username' => 'instruktur_futsal',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->instrukturUser->assignRole('Instruktur Ekskul');

        $this->ta = TahunAjaran::where('is_active', true)->firstOrFail();
        $this->semester = Semester::where('tahun_ajaran_id', $this->ta->id)->where('is_active', true)->first()
            ?? Semester::where('tahun_ajaran_id', $this->ta->id)->firstOrFail();

        // Rombels
        $pplg = \App\Modules\Akademik\Models\Jurusan::where('kode', 'PPLG')->firstOrFail();
        $this->rombelX = Rombel::where('tingkat', 'X')->first()
            ?? Rombel::create(['nama' => 'X PPLG 1', 'tahun_ajaran_id' => $this->ta->id, 'jurusan_id' => $pplg->id, 'tingkat' => 'X', 'nomor_urut' => 1]);

        $this->rombelXI = Rombel::where('tingkat', 'XI')->first()
            ?? Rombel::create(['nama' => 'XI PPLG 1', 'tahun_ajaran_id' => $this->ta->id, 'jurusan_id' => $pplg->id, 'tingkat' => 'XI', 'nomor_urut' => 1]);

        // Siswas
        $this->siswaX1 = Siswa::create([
            'nama' => 'Ahmad Siswa X-1',
            'nisn' => '0091112221',
            'nipd' => '1021001',
            'rombel_id' => $this->rombelX->id,
            'is_active' => true,
        ]);
        $this->siswaX2 = Siswa::create([
            'nama' => 'Budi Siswa X-2',
            'nisn' => '0091112222',
            'nipd' => '1021002',
            'rombel_id' => $this->rombelX->id,
            'is_active' => true,
        ]);
        $this->siswaXI = Siswa::create([
            'nama' => 'Citra Siswa XI',
            'nisn' => '0081112223',
            'nipd' => '1020003',
            'rombel_id' => $this->rombelXI->id,
            'is_active' => true,
        ]);

        // Ekskuls
        $this->pramuka = Ekstrakurikuler::create([
            'nama' => 'Pramuka (Gugus Depan)',
            'is_active' => true,
            'is_wajib' => true,
            'hari_latihan' => 'Jumat',
            'jam_mulai' => '15:30:00',
            'jam_selesai' => '17:00:00',
            'tempat' => 'Lapangan Utama',
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'threshold_a' => 90,
            'threshold_b' => 80,
            'threshold_c' => 70,
        ]);

        $this->futsal = Ekstrakurikuler::create([
            'nama' => 'Futsal & Sepakbola',
            'instruktur_user_id' => $this->instrukturUser->id,
            'is_active' => true,
            'is_wajib' => false,
            'hari_latihan' => 'Sabtu',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '10:00:00',
            'tempat' => 'Lapangan Futsal',
            'bobot_presensi' => 30,
            'bobot_penilaian' => 70,
            'threshold_a' => 90,
            'threshold_b' => 80,
            'threshold_c' => 70,
        ]);
    }

    public function test_guest_cannot_access_ekskul_pages(): void
    {
        $this->get(route('ekskul.index'))->assertRedirect('/login');
        $this->get(route('ekskul.anggota'))->assertRedirect('/login');
        $this->get(route('ekskul.setting'))->assertRedirect('/login');
        $this->get(route('ekskul.presensi', $this->futsal->id))->assertRedirect('/login');
        $this->get(route('ekskul.penilaian', $this->futsal->id))->assertRedirect('/login');
        $this->get(route('ekskul.rekap'))->assertRedirect('/login');
    }

    public function test_authenticated_admin_can_access_all_ekskul_submodules(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('ekskul.index'))->assertOk();
        $this->get(route('ekskul.anggota'))->assertOk();
        $this->get(route('ekskul.setting'))->assertOk();
        $this->get(route('ekskul.presensi', $this->futsal->id))->assertOk();
        $this->get(route('ekskul.penilaian', $this->futsal->id))->assertOk();
        $this->get(route('ekskul.rekap'))->assertOk();
    }

    public function test_instructor_cannot_access_setting_submodule_but_can_access_presensi_and_penilaian(): void
    {
        // Tanpa permission ekskul.kelola -> instruktur ditolak (403)
        $this->actingAs($this->instrukturUser)
            ->get(route('ekskul.index'))
            ->assertForbidden();

        \Spatie\Permission\Models\Permission::findOrCreate('ekskul.kelola', 'web');
        \Spatie\Permission\Models\Permission::findOrCreate('ekskul.setting', 'web');
        $this->instrukturUser->givePermissionTo('ekskul.kelola');

        $this->actingAs($this->instrukturUser->fresh());

        // Instruktur dilarang mengakses sub-modul setting (403 Forbidden)
        $this->get(route('ekskul.setting'))->assertForbidden();

        // Instruktur dapat mengakses kegiatan, presensi dan penilaian ekskul binaannya
        $this->get(route('ekskul.index'))->assertOk();
        $this->get(route('ekskul.presensi', $this->futsal->id))->assertOk();
        $this->get(route('ekskul.penilaian', $this->futsal->id))->assertOk();
    }

    public function test_auto_enroll_pramuka_kelas_x_enrolls_all_grade_x_students(): void
    {
        $service = app(EkstrakurikulerService::class);
        $result = $service->autoEnrollPramukaKelasX($this->semester->id);

        $this->assertTrue($result['success']);
        $this->assertGreaterThanOrEqual(2, $result['count']);

        // Siswa X1 dan X2 harus terdaftar di Pramuka
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->pramuka->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->pramuka->id,
            'siswa_id' => $this->siswaX2->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Siswa XI tidak boleh terdaftar otomatis di Pramuka
        $this->assertDatabaseMissing('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->pramuka->id,
            'siswa_id' => $this->siswaXI->id,
        ]);
    }

    public function test_student_compliance_detects_missing_choice_ekskul(): void
    {
        $service = app(EkstrakurikulerService::class);

        // Awal: Siswa X1 auto-enrolled di Pramuka (Wajib), tapi belum memilih ekskul pilihan
        $service->autoEnrollPramukaKelasX($this->semester->id);

        $audit = $service->checkStudentCompliance($this->semester->id);

        // Siswa X1 harus masuk daftar non-compliant karena belum punya ekskul pilihan
        $nonCompliantIds = collect($audit['non_compliant_list'])->pluck('siswa.id')->all();
        $this->assertContains($this->siswaX1->id, $nonCompliantIds);

        // Sekarang daftarkan siswa X1 ke Futsal (Pilihan)
        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        $auditAfter = $service->checkStudentCompliance($this->semester->id);
        $compliantIds = collect($auditAfter['compliant_list'])->pluck('siswa.id')->all();
        $this->assertContains($this->siswaX1->id, $compliantIds);
    }

    public function test_weekly_attendance_session_calculates_percentage_accurately(): void
    {
        $service = app(EkstrakurikulerService::class);

        // Daftarkan siswa ke Futsal
        $anggota = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Buat 4 sesi mingguan: Siswa hadir 3 kali, tidak hadir 1 kali
        for ($i = 1; $i <= 4; $i++) {
            $sesi = EkskulPresensi::create([
                'ekstrakurikuler_id' => $this->futsal->id,
                'semester_id' => $this->semester->id,
                'pertemuan_ke' => $i,
                'tanggal' => now()->subWeeks(4 - $i)->toDateString(),
            ]);

            EkskulPresensiDetail::create([
                'ekskul_presensi_id' => $sesi->id,
                'siswa_id' => $this->siswaX1->id,
                'status' => ($i === 4) ? 'Tidak Hadir' : 'Hadir',
            ]);
        }

        // Recalculate
        $service->recalculateAttendance($this->futsal->id, $this->semester->id);

        $anggota->refresh();
        $this->assertEquals(4, $anggota->total_pertemuan);
        $this->assertEquals(3, $anggota->total_hadir);
        $this->assertEquals(75.00, $anggota->persentase_kehadiran);
        $this->assertEquals(75.00, $anggota->nilai_presensi);
    }

    public function test_final_grade_weighted_calculation_and_predikat_thresholds(): void
    {
        $service = app(EkstrakurikulerService::class);

        // Anggota dengan kehadiran 80%
        $anggota = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'total_pertemuan' => 10,
            'total_hadir' => 8,
            'persentase_kehadiran' => 80.00,
            'nilai_presensi' => 80.00,
            'status_keanggotaan' => 'aktif',
        ]);

        // 1. 80*0.3 + 95*0.7 = 90.5 => Sangat Baik (>= 90)
        $gradeSB = $service->calculateFinalGrade($anggota, 'SAS', 95.00);
        $this->assertEquals(90.50, $gradeSB['nilai_angka']);
        $this->assertEquals('Sangat Baik', $gradeSB['nilai_huruf']);

        // 2. 80*0.3 + 90*0.7 = 87.0 => Baik Sekali (85..89.99)
        $gradeBS = $service->calculateFinalGrade($anggota, 'SAS', 90.00);
        $this->assertEquals(87.00, $gradeBS['nilai_angka']);
        $this->assertEquals('Baik Sekali', $gradeBS['nilai_huruf']);

        // 3. 80*0.3 + 80*0.7 = 80.0 => Baik (80..84.99)
        $gradeB = $service->calculateFinalGrade($anggota, 'SAS', 80.00);
        $this->assertEquals(80.00, $gradeB['nilai_angka']);
        $this->assertEquals('Baik', $gradeB['nilai_huruf']);

        // 4. 80*0.3 + 75*0.7 = 76.5 => Cukup Baik (75..79.99)
        $gradeCB = $service->calculateFinalGrade($anggota, 'SAS', 75.00);
        $this->assertEquals(76.50, $gradeCB['nilai_angka']);
        $this->assertEquals('Cukup Baik', $gradeCB['nilai_huruf']);

        // 5. 80*0.3 + 68*0.7 = 71.6 => Cukup (70..74.99)
        $gradeC = $service->calculateFinalGrade($anggota, 'SAS', 68.00);
        $this->assertEquals(71.60, $gradeC['nilai_angka']);
        $this->assertEquals('Cukup', $gradeC['nilai_huruf']);

        // 6. 80*0.3 + 55*0.7 = 62.5 => Kurang Baik (60..69.99)
        $gradeKB = $service->calculateFinalGrade($anggota, 'SAS', 55.00);
        $this->assertEquals(62.50, $gradeKB['nilai_angka']);
        $this->assertEquals('Kurang Baik', $gradeKB['nilai_huruf']);

        // 7. 80*0.3 + 45*0.7 = 55.5 => Sangat Kurang (< 60)
        $gradeSK = $service->calculateFinalGrade($anggota, 'SAS', 45.00);
        $this->assertEquals(55.50, $gradeSK['nilai_angka']);
        $this->assertEquals('Sangat Kurang', $gradeSK['nilai_huruf']);
    }

    public function test_livewire_penilaian_saves_and_syncs_to_rapor_columns(): void
    {
        $this->actingAs($this->admin);

        $anggota = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'nilai_presensi' => 100.00,
            'status_keanggotaan' => 'aktif',
        ]);

        Livewire::test(EkstrakurikulerPenilaian::class, ['ekskul_id' => $this->futsal->id])
            ->set('activePeriod', 'SAS')
            ->set('nilaiData.' . $this->siswaX1->id . '.nilai_asesmen', 88)
            ->call('saveNilai')
            ->assertHasNoErrors();

        $anggota->refresh();
        $this->assertEquals(88.00, $anggota->sas);
        // (100 * 0.3 = 30) + (88 * 0.7 = 61.6) = 91.6
        $this->assertEquals(91.60, $anggota->nilai_angka);
        $this->assertEquals('Sangat Baik', $anggota->nilai_huruf);
        $this->assertNotEmpty($anggota->deskripsi);
    }

    public function test_student_can_mutasi_to_another_choice_ekskul(): void
    {
        $this->actingAs($this->admin);

        // Anggota lama di Futsal
        $oldAnggota = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        $basket = Ekstrakurikuler::create([
            'nama' => 'Basket Club',
            'is_active' => true,
            'is_wajib' => false,
        ]);

        // Uji drill down ke UPD dan mutasi siswa
        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->assertSee('Futsal & Sepakbola')
            ->call('selectEkskul', $this->futsal->id)
            ->assertSet('selectedEkskulDetailId', $this->futsal->id)
            ->assertSee($this->siswaX1->nama)
            ->call('openTransferModal', $oldAnggota->id)
            ->set('targetEkskulId', $basket->id)
            ->set('transferCatatan', 'Ingin fokus ke basket')
            ->call('executeTransfer')
            ->assertHasNoErrors();

        $oldAnggota->refresh();
        $this->assertEquals('pindah', $oldAnggota->status_keanggotaan);

        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $basket->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);
    }

    public function test_mass_transfer_students_to_another_upd(): void
    {
        $this->actingAs($this->admin);

        $anggota1 = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);
        $anggota2 = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX2->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        $pmr = Ekstrakurikuler::create([
            'nama' => 'PMR (Palang Merah Remaja)',
            'is_active' => true,
            'is_wajib' => false,
        ]);

        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->call('selectEkskul', $this->futsal->id)
            ->set('selectedAnggotaIdsForTransfer', [$anggota1->id, $anggota2->id])
            ->call('openMassTransferModal')
            ->assertSet('isMassTransfer', true)
            ->set('targetEkskulId', $pmr->id)
            ->set('transferCatatan', 'Mutasi massal ke PMR')
            ->call('executeTransfer')
            ->assertHasNoErrors();

        $anggota1->refresh();
        $anggota2->refresh();
        $this->assertEquals('pindah', $anggota1->status_keanggotaan);
        $this->assertEquals('pindah', $anggota2->status_keanggotaan);

        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaX1->id,
            'status_keanggotaan' => 'aktif',
        ]);
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaX2->id,
            'status_keanggotaan' => 'aktif',
        ]);
    }

    public function test_student_compliance_for_grade_xi_and_xii(): void
    {
        $service = app(EkstrakurikulerService::class);
        $pplg = \App\Modules\Akademik\Models\Jurusan::where('kode', 'PPLG')->firstOrFail();

        // Buat rombel XII dan siswanya
        $rombelXII = Rombel::create([
            'nama' => 'XII PPLG 1',
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $pplg->id,
            'tingkat' => 'XII',
            'nomor_urut' => 1,
        ]);
        $siswaXII = Siswa::create([
            'nama' => 'Dimas Siswa XII',
            'nisn' => '0071112224',
            'rombel_id' => $rombelXII->id,
            'is_active' => true,
        ]);

        // 1. Siswa XI belum punya UPD apapun -> non-compliant ("Belum Memilih UPD")
        $audit = $service->checkStudentCompliance($this->semester->id);
        $nonCompliantMap = collect($audit['non_compliant_list'])->keyBy('siswa.id');
        $this->assertArrayHasKey($this->siswaXI->id, $nonCompliantMap);
        $this->assertEquals('Belum Memilih UPD', $nonCompliantMap[$this->siswaXI->id]['status_text']);

        // 2. Siswa XII tanpa UPD -> TETAP COMPLIANT (Bebas Kewajiban UPD)
        $compliantMap = collect($audit['compliant_list'])->keyBy('siswa.id');
        $this->assertArrayHasKey($siswaXII->id, $compliantMap);
        $this->assertEquals('Bebas Kewajiban UPD (Tingkat XII)', $compliantMap[$siswaXII->id]['status_text']);
        $this->assertArrayNotHasKey($siswaXII->id, $nonCompliantMap);

        // 3. Siswa XI memilih 1 UPD (Futsal, tanpa Pramuka) -> LANGSUNG COMPLIANT!
        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaXI->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        $auditAfter = $service->checkStudentCompliance($this->semester->id);
        $compliantMapAfter = collect($auditAfter['compliant_list'])->keyBy('siswa.id');
        $this->assertArrayHasKey($this->siswaXI->id, $compliantMapAfter);
        $this->assertEquals('Lengkap (1 UPD)', $compliantMapAfter[$this->siswaXI->id]['status_text']);
    }

    public function test_livewire_targeted_enroll_student_from_compliance_audit(): void
    {
        $this->actingAs($this->admin);

        // Uji alur modal daftarkan untuk siswa X2 yang belum ada UPD
        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->set('activeTab', 'kepatuhan')
            ->call('openEnrollSiswaModal', $this->siswaX2->id, true)
            ->assertSet('showEnrollModal', true)
            ->assertSet('enrollingSiswaId', $this->siswaX2->id)
            ->assertSet('enrollingMissingPramuka', true)
            // 1-Klik cepat daftar Pramuka
            ->call('quickEnrollPramuka')
            ->assertSet('showEnrollModal', false);

        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->pramuka->id,
            'siswa_id' => $this->siswaX2->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Uji alur pilih UPD lain untuk siswa XI
        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->set('activeTab', 'kepatuhan')
            ->call('openEnrollSiswaModal', $this->siswaXI->id, false)
            ->assertSet('showEnrollModal', true)
            ->assertSet('enrollingMissingPramuka', false)
            ->set('enrollingTargetEkskulId', $this->futsal->id)
            ->call('saveEnrollSiswa')
            ->assertSet('showEnrollModal', false);

        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaXI->id,
            'status_keanggotaan' => 'aktif',
        ]);
    }

    public function test_generate_template_for_choice_ekskul_and_reject_wajib(): void
    {
        $excelService = app(EkskulExcelService::class);

        // 1. Sukses generate untuk UPD Pilihan
        $spreadsheet = $excelService->generateTemplateForEkskul($this->futsal->id);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertEquals('NIS', $sheet->getCell('A4')->getValue());
        $this->assertEquals('Nama Siswa', $sheet->getCell('B4')->getValue());
        $this->assertStringContainsString('FUTSAL', (string) $sheet->getCell('A1')->getValue());

        // 2. Wajib ditolak jika ekskul adalah Pramuka (is_wajib = true)
        $this->expectException(\InvalidArgumentException::class);
        $excelService->generateTemplateForEkskul($this->pramuka->id);
    }

    public function test_preview_and_commit_import_per_ekskul_supports_two_choice_upds_and_enforces_limit(): void
    {
        $excelService = app(EkskulExcelService::class);

        $pmr = Ekstrakurikuler::create([
            'nama' => 'PMR',
            'is_active' => true,
            'is_wajib' => false,
        ]);
        $basket = Ekstrakurikuler::create([
            'nama' => 'Basket',
            'is_active' => true,
            'is_wajib' => false,
        ]);

        // Siswa X1 awalnya aktif di 1 UPD pilihan (Futsal) -> boleh tambah PMR sebagai UPD ke-2 tanpa mutasi
        $futsalAnggotaX1 = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Siswa XI sudah aktif di 2 UPD pilihan (Futsal + Basket) -> harus ditolak saat import ke PMR
        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaXI->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);
        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $basket->id,
            'siswa_id' => $this->siswaXI->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Siswa X2 belum punya UPD pilihan apapun -> new (UPD ke-1)

        // Buat temporary Excel file untuk import ke PMR
        $tempSpreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $tempSheet = $tempSpreadsheet->getActiveSheet();
        $tempSheet->setCellValue('A4', 'NIS');
        $tempSheet->setCellValue('B4', 'Nama Siswa');

        $tempSheet->setCellValue('A5', '1021001'); // X1 -> new_second
        $tempSheet->setCellValue('B5', 'Ahmad Siswa X-1');

        $tempSheet->setCellValue('A6', '1021002'); // X2 -> new
        $tempSheet->setCellValue('B6', 'Budi Siswa X-2');

        $tempSheet->setCellValue('A7', '1020003'); // XI -> limit_reached
        $tempSheet->setCellValue('B7', 'Citra Siswa XI');

        $tempSheet->setCellValue('A8', '9999999'); // error
        $tempSheet->setCellValue('B8', 'Siswa Palsu');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_import_') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($tempSpreadsheet);
        $writer->save($tempPath);

        // 1. Preview
        $preview = $excelService->previewImportPerEkskul($tempPath, $pmr->id, $this->semester->id);

        $this->assertEquals(4, $preview['total_rows']);
        $this->assertEquals(2, $preview['valid_count']);
        $this->assertEquals(1, $preview['new_count']);
        $this->assertEquals(1, $preview['second_count']);
        $this->assertEquals(1, $preview['limit_count']);
        $this->assertEquals(2, $preview['error_count']);

        $rowsByNis = collect($preview['rows'])->keyBy('nis');
        $this->assertEquals('new_second', $rowsByNis['1021001']['status']);
        $this->assertStringContainsString('Tambah UPD ke-2', $rowsByNis['1021001']['label']);
        $this->assertEquals('new', $rowsByNis['1021002']['status']);
        $this->assertEquals('limit_reached', $rowsByNis['1020003']['status']);
        $this->assertFalse($rowsByNis['1020003']['is_valid']);
        $this->assertEquals('error', $rowsByNis['9999999']['status']);

        // 2. Commit
        $commitResult = $excelService->commitImportPerEkskul($preview['rows'], $pmr->id, $this->semester->id);
        $this->assertTrue($commitResult['success']);
        $this->assertEquals(2, $commitResult['total_processed']);
        $this->assertEquals(1, $commitResult['new_count']);
        $this->assertEquals(1, $commitResult['second_count']);

        // Verifikasi di Database:
        // Siswa X1 aktif di PMR DAN tetap aktif di Futsal (tidak dimutasi)
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaX1->id,
            'status_keanggotaan' => 'aktif',
        ]);
        $futsalAnggotaX1->refresh();
        $this->assertEquals('aktif', $futsalAnggotaX1->status_keanggotaan);

        // Siswa X2 aktif di PMR
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaX2->id,
            'status_keanggotaan' => 'aktif',
        ]);

        // Siswa XI TIDAK didaftarkan ke PMR karena sudah memiliki 2 UPD pilihan aktif
        $this->assertDatabaseMissing('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaXI->id,
        ]);

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }

    public function test_livewire_import_tab_preview_and_commit(): void
    {
        $this->actingAs($this->admin);

        // Buat file Excel test
        $tempSpreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $tempSheet = $tempSpreadsheet->getActiveSheet();
        $tempSheet->setCellValue('A4', 'NIS');
        $tempSheet->setCellValue('B4', 'Nama Siswa');
        $tempSheet->setCellValue('A5', '1021001');
        $tempSheet->setCellValue('B5', 'Ahmad Siswa X-1');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_lw_import_') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($tempSpreadsheet);
        $writer->save($tempPath);

        $uploadedFile = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'test_import.xlsx',
            file_get_contents($tempPath)
        );

        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->set('activeTab', 'import')
            ->set('importMode', 'per_ekskul')
            ->set('selectedImportEkskulId', $this->futsal->id)
            ->set('importFile', $uploadedFile)
            ->call('processUploadPreview')
            ->assertHasNoErrors()
            ->call('commitImport')
            ->assertSet('importPreviewData', null);

        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'status_keanggotaan' => 'aktif',
        ]);

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }

    public function test_livewire_penilaian_supports_7_predikat_direct_selection_and_isolates_sts_vs_sas(): void
    {
        $this->actingAs($this->admin);

        $anggota = EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'nilai_presensi' => 100.00,
            'status_keanggotaan' => 'aktif',
        ]);

        // Simpan predikat kualitatif langsung "Sangat Kurang" di periode STS 1
        Livewire::test(EkstrakurikulerPenilaian::class, ['ekskul_id' => $this->futsal->id])
            ->set('activePeriod', 'STS 1')
            ->set('nilaiData.' . $this->siswaX1->id . '.nilai_huruf', 'Sangat Kurang')
            ->call('saveNilai')
            ->assertHasNoErrors();

        $anggota->refresh();
        $this->assertEquals('Sangat Kurang', $anggota->nilai_huruf);
        $this->assertEquals(55.00, $anggota->sts_1);
        $this->assertEquals('Sangat Kurang', $anggota->evaluations['STS 1']['nilai_huruf']);
        $this->assertTrue($anggota->evaluations['STS 1']['predikat_manual']);

        // Pindah ke tab SAS harus kosong (tidak bocor nilai STS 1)
        Livewire::test(EkstrakurikulerPenilaian::class, ['ekskul_id' => $this->futsal->id])
            ->set('activePeriod', 'SAS')
            ->assertSet('nilaiData.' . $this->siswaX1->id . '.nilai_asesmen', null)
            ->assertSet('nilaiData.' . $this->siswaX1->id . '.nilai_huruf', '');
    }

    public function test_manual_add_anggota_enforces_max_two_choice_upds(): void
    {
        $this->actingAs($this->admin);

        $pmr = Ekstrakurikuler::create(['nama' => 'PMR', 'is_active' => true, 'is_wajib' => false]);
        $basket = Ekstrakurikuler::create(['nama' => 'Basket', 'is_active' => true, 'is_wajib' => false]);

        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $this->futsal->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);
        EkstrakurikulerAnggota::create([
            'ekstrakurikuler_id' => $pmr->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
            'status_keanggotaan' => 'aktif',
        ]);

        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->set('selectedEkskulId', $basket->id)
            ->set('selectedSiswaIds', [$this->siswaX1->id])
            ->call('saveAddAnggota');

        $this->assertDatabaseMissing('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $basket->id,
            'siswa_id' => $this->siswaX1->id,
        ]);
    }

    public function test_master_csv_import_syncs_upd_senbud_mapil_and_pramuka_idempotently(): void
    {
        $masterService = app(UpdSenbudMasterImportService::class);

        $csvContent = implode("\n", [
            'NIS,NIS,NAMA,UPD 1,NILAI 1 (STS),NILAI 1 (SAS),UPD 2,NILAI 2 (STS),NILAI 2 (SAS),NAMA SENBUD ,MAPEL PILIHAN',
            ',,,,,,,,,,',
            '1,1021001,Ahmad Siswa X-1,Bola Basket,Baik Sekali,,PMR,Cukup Baik,,Seni Rupa,Koding dan Kecerdasan Artifisial',
            '2,1020003,Citra Siswa XI,Paskibra,Sangat Kurang,,,,,Paduan Suara,Kelas Bekerja PPLG',
        ]);

        $csvPath = tempnam(sys_get_temp_dir(), 'master_csv_') . '.csv';
        file_put_contents($csvPath, $csvContent);

        $preview = $masterService->parseAndPreview($csvPath, $this->semester->id);
        $this->assertEquals(2, $preview['summary']['matched_students']);
        $this->assertEquals(0, $preview['summary']['error_count']);
        $this->assertEquals(3, $preview['summary']['upd_entries']);
        $this->assertEquals(3, $preview['summary']['sts_count']);

        $res1 = $masterService->commitImport($preview, $this->semester->id, [
            'sync_upd' => true,
            'sync_senbud' => true,
            'sync_mapil' => true,
            'auto_enroll_pramuka' => true,
        ]);

        $this->assertEquals(2, $res1['students_processed']);
        $this->assertEquals(3, $res1['upd_memberships_synced']);
        $this->assertEquals(2, $res1['senbud_synced']);
        $this->assertEquals(2, $res1['mapil_synced']);

        // Alias Bola Basket -> Basket
        $basket = Ekstrakurikuler::where('nama', 'Basket')->firstOrFail();
        $x1Basket = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $basket->id)
            ->where('siswa_id', $this->siswaX1->id)
            ->where('semester_id', $this->semester->id)
            ->firstOrFail();
        $this->assertEquals('Baik Sekali', $x1Basket->nilai_huruf);
        $this->assertEquals('Baik Sekali', $x1Basket->evaluations['STS 1']['nilai_huruf']);

        // Sangat Kurang pada siswa XI dipertahankan apa adanya
        $paskibra = Ekstrakurikuler::where('nama', 'Paskibra')->firstOrFail();
        $xiPaskibra = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $paskibra->id)
            ->where('siswa_id', $this->siswaXI->id)
            ->where('semester_id', $this->semester->id)
            ->firstOrFail();
        $this->assertEquals('Sangat Kurang', $xiPaskibra->nilai_huruf);

        // Pramuka X otomatis terdaftar untuk siswa X1 & X2
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $this->pramuka->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
        ]);

        // Seni Budaya & Mapel Pilihan tersinkronisasi
        $seniRupa = SeniBudaya::where('nama', 'Seni Rupa')->firstOrFail();
        $this->assertDatabaseHas('seni_budaya_anggotas', [
            'seni_budaya_id' => $seniRupa->id,
            'siswa_id' => $this->siswaX1->id,
            'semester_id' => $this->semester->id,
        ]);
        $mapilBkr = MapelPilihan::where('kode', 'BKR-PPLG')->firstOrFail();
        $this->assertDatabaseHas('mapel_pilihan_anggotas', [
            'mapel_pilihan_id' => $mapilBkr->id,
            'siswa_id' => $this->siswaXI->id,
        ]);

        // Uji idempotensi (jalankan ulang tanpa duplikasi)
        $masterService->commitImport($preview, $this->semester->id);
        $this->assertEquals(
            1,
            EkstrakurikulerAnggota::where('ekstrakurikuler_id', $basket->id)
                ->where('siswa_id', $this->siswaX1->id)
                ->where('semester_id', $this->semester->id)
                ->count()
        );
        $this->assertEquals(
            1,
            MapelPilihanAnggota::where('mapel_pilihan_id', $mapilBkr->id)
                ->where('siswa_id', $this->siswaXI->id)
                ->count()
        );

        @unlink($csvPath);
    }

    public function test_master_csv_import_updates_sas_without_overwriting_sts1(): void
    {
        $masterService = app(UpdSenbudMasterImportService::class);

        $csvSts = implode("\n", [
            'NIS,NIS,NAMA,UPD 1,NILAI 1 (STS),NILAI 1 (SAS),UPD 2,NILAI 2 (STS),NILAI 2 (SAS),NAMA SENBUD ,MAPEL PILIHAN',
            '1,1021001,Ahmad Siswa X-1,Basket,Baik Sekali,,,,,Seni Musik,Koding dan Kecerdasan Artifisial',
        ]);
        $path1 = tempnam(sys_get_temp_dir(), 'sts_') . '.csv';
        file_put_contents($path1, $csvSts);
        $masterService->commitImport($masterService->parseAndPreview($path1, $this->semester->id), $this->semester->id);

        // Sekarang upload file dengan kolom SAS terisi "Sangat Baik"
        $csvSas = implode("\n", [
            'NIS,NIS,NAMA,UPD 1,NILAI 1 (STS),NILAI 1 (SAS),UPD 2,NILAI 2 (STS),NILAI 2 (SAS),NAMA SENBUD ,MAPEL PILIHAN',
            '1,1021001,Ahmad Siswa X-1,Basket,Baik Sekali,Sangat Baik,,,,Seni Musik,Koding dan Kecerdasan Artifisial',
        ]);
        $path2 = tempnam(sys_get_temp_dir(), 'sas_') . '.csv';
        file_put_contents($path2, $csvSas);
        $masterService->commitImport($masterService->parseAndPreview($path2, $this->semester->id), $this->semester->id);

        $basket = Ekstrakurikuler::where('nama', 'Basket')->firstOrFail();
        $anggota = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $basket->id)
            ->where('siswa_id', $this->siswaX1->id)
            ->where('semester_id', $this->semester->id)
            ->firstOrFail();

        $this->assertEquals('Baik Sekali', $anggota->evaluations['STS 1']['nilai_huruf']);
        $this->assertEquals('Sangat Baik', $anggota->evaluations['SAS']['nilai_huruf']);
        $this->assertEquals('Sangat Baik', $anggota->nilai_huruf);

        // Upload ulang file tanpa SAS (SAS kosong) tidak menghapus SAS yang sudah ada
        $masterService->commitImport($masterService->parseAndPreview($path1, $this->semester->id), $this->semester->id);
        $anggota->refresh();
        $this->assertEquals('Sangat Baik', $anggota->evaluations['SAS']['nilai_huruf']);

        @unlink($path1);
        @unlink($path2);
    }

    public function test_livewire_master_import_tab_preview_and_commit(): void
    {
        $this->actingAs($this->admin);

        $csvContent = implode("\n", [
            'NIS,NIS,NAMA,UPD 1,NILAI 1 (STS),NILAI 1 (SAS),UPD 2,NILAI 2 (STS),NILAI 2 (SAS),NAMA SENBUD ,MAPEL PILIHAN',
            '1,1021001,Ahmad Siswa X-1,Panahan,Cukup Baik,,,,,Teater,Koding dan Kecerdasan Artifisial',
        ]);

        $uploadedFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('master.csv', $csvContent);

        Livewire::test(EkstrakurikulerAnggotaIndex::class)
            ->set('activeTab', 'import')
            ->set('importMode', 'master')
            ->set('masterImportFile', $uploadedFile)
            ->call('processMasterPreview')
            ->assertHasNoErrors()
            ->call('commitMasterImport')
            ->assertSet('masterPreviewData', null);

        $panahan = Ekstrakurikuler::where('nama', 'Panahan')->firstOrFail();
        $this->assertDatabaseHas('ekstrakurikuler_anggotas', [
            'ekstrakurikuler_id' => $panahan->id,
            'siswa_id' => $this->siswaX1->id,
            'nilai_huruf' => 'Cukup Baik',
        ]);
        $teater = SeniBudaya::where('nama', 'Teater')->firstOrFail();
        $this->assertDatabaseHas('seni_budaya_anggotas', [
            'seni_budaya_id' => $teater->id,
            'siswa_id' => $this->siswaX1->id,
        ]);
    }
}
