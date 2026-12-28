<?php

namespace Tests\Feature\Kepesantrenan;

use App\Core\Support\PermissionSync;
use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Program;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kepesantrenan\Database\Seeders\QuranSurahSeeder;
use App\Modules\Kepesantrenan\Livewire\HafalanInput;
use App\Modules\Kepesantrenan\Livewire\HalaqohIndex;
use App\Modules\Kepesantrenan\Livewire\KamarIndex;
use App\Modules\Kepesantrenan\Livewire\RekapHafalanIndex;
use App\Modules\Kepesantrenan\Models\PesantrenHafalanSiswa;
use App\Modules\Kepesantrenan\Models\PesantrenHalaqoh;
use App\Modules\Kepesantrenan\Models\PesantrenHalaqohPresensi;
use App\Modules\Kepesantrenan\Models\PesantrenHalaqohPresensiDetail;
use App\Modules\Kepesantrenan\Models\PesantrenKamar;
use App\Modules\Kepesantrenan\Services\HafalanRankService;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\PortalSiswa\Livewire\KepesantrenanSiswa;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KepesantrenanModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $studentUser;

    protected Siswa $siswaUnggulan;

    protected TahunAjaran $tahunAjaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->seed(QuranSurahSeeder::class);
        PermissionSync::run();

        $this->tahunAjaran = TahunAjaran::create([
            'nama' => '2026/2027',
            'is_active' => true,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
        ]);

        $programUnggulan = Program::firstOrCreate(
            ['kode' => 'UNG'],
            ['nama' => 'Unggulan', 'deskripsi' => 'Program Unggulan', 'is_active' => true]
        );

        $this->adminUser = User::factory()->create([
            'username' => 'admin_test',
            'is_active' => true,
        ]);
        $this->adminUser->assignRole(User::SUPER_ADMIN_ROLE);

        $this->studentUser = User::factory()->create([
            'username' => 'santri_test',
            'is_active' => true,
        ]);
        $this->studentUser->assignRole('Siswa');

        $this->siswaUnggulan = Siswa::create([
            'user_id' => $this->studentUser->id,
            'nama' => 'Ahmad Santri Unggulan',
            'nipd' => '12345678',
            'nisn' => '9988776655',
            'jk' => 'L',
            'program_id' => $programUnggulan->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    public function test_rank_calculation_mlbb_tiers(): void
    {
        $this->assertEquals('Warrior', HafalanRankService::getRankFromJuz(0.2)['tier']);
        $this->assertEquals('Elite', HafalanRankService::getRankFromJuz(0.7)['tier']);
        $this->assertEquals('Master', HafalanRankService::getRankFromJuz(1.2)['tier']);
        $this->assertEquals('Grandmaster', HafalanRankService::getRankFromJuz(1.7)['tier']);
        $this->assertEquals('Epic', HafalanRankService::getRankFromJuz(2.2)['tier']);
        $this->assertEquals('Legend', HafalanRankService::getRankFromJuz(2.7)['tier']);
        $this->assertEquals('Mythic', HafalanRankService::getRankFromJuz(3.2)['tier']);
        $this->assertEquals('Mythical Honor', HafalanRankService::getRankFromJuz(4.5)['tier']);
        $this->assertEquals('Mythical Glory', HafalanRankService::getRankFromJuz(5.5)['tier']);
        $this->assertEquals('Mythical Immortal', HafalanRankService::getRankFromJuz(7.5)['tier']);
    }

    public function test_kamar_crud_and_mudabbir_plotting(): void
    {
        $this->actingAs($this->adminUser);

        Livewire::test(KamarIndex::class)
            ->set('nama_kamar', 'Kamar Al-Fatih 01')
            ->set('gedung', 'Gedung Asrama Putra Lt 1')
            ->set('jenis_kelamin', 'L')
            ->set('kapasitas', 8)
            ->call('saveKamar');

        $this->assertDatabaseHas('pesantren_kamars', [
            'nama_kamar' => 'Kamar Al-Fatih 01',
            'jenis_kelamin' => 'L',
        ]);

        $kamar = PesantrenKamar::first();

        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->set('selectedSiswaId', $this->siswaUnggulan->id)
            ->set('selectedPeran', 'mudabbir')
            ->call('addSiswaToKamar');

        $this->assertDatabaseHas('pesantren_kamar_siswas', [
            'kamar_id' => $kamar->id,
            'siswa_id' => $this->siswaUnggulan->id,
            'peran' => 'mudabbir',
        ]);

        $this->assertEquals(1, $kamar->mudabbirs()->count());

        // Pastikan pivot->id terpanggil dengan baik melalui withPivot('id')
        $kamar->load(['siswas.rombel']);
        $this->assertNotNull($kamar->siswas->first()->pivot->id);
        $pivotId = $kamar->siswas->first()->pivot->id;

        // Uji togglePeran tanpa argumen tidak melempar BindingResolutionException
        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->call('togglePeran')
            ->assertOk();

        // Uji togglePeran dengan pivot id
        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->call('togglePeran', $pivotId)
            ->assertOk();

        $this->assertDatabaseHas('pesantren_kamar_siswas', [
            'id' => $pivotId,
            'peran' => 'anggota',
        ]);

        // Uji togglePeran dengan fallback siswa_id
        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->call('togglePeran', null, $this->siswaUnggulan->id)
            ->assertOk();

        $this->assertDatabaseHas('pesantren_kamar_siswas', [
            'id' => $pivotId,
            'peran' => 'mudabbir',
        ]);

        // Uji removeSiswaFromKamar tanpa argumen aman
        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->call('removeSiswaFromKamar')
            ->assertOk();

        // Uji removeSiswaFromKamar
        Livewire::test(KamarIndex::class)
            ->call('openPlotting', $kamar->id)
            ->call('removeSiswaFromKamar', $pivotId)
            ->assertOk();

        $this->assertDatabaseMissing('pesantren_kamar_siswas', [
            'id' => $pivotId,
        ]);
    }

    public function test_hafalan_input_and_setoran_audit(): void
    {
        $this->actingAs($this->adminUser);

        // Pilih santri unggulan dan tandai Al-Fatihah ayat 1 s/d 7
        Livewire::test(HafalanInput::class)
            ->call('selectSiswa', $this->siswaUnggulan->id)
            ->set('rangeSurahId', 1)
            ->set('rangeStart', 1)
            ->set('rangeEnd', 7)
            ->call('applyRange')
            ->set('setoranTanggal', now()->toDateString())
            ->set('setoranJenis', 'ziyadah')
            ->set('setoranPredikat', 'mumtaz')
            ->set('setoranCatatan', 'Tajwid dan makhraj sangat baik')
            ->call('saveProgress');

        // Pastikan 7 ayat tersimpan di database
        $this->assertEquals(7, PesantrenHafalanSiswa::where('siswa_id', $this->siswaUnggulan->id)->count());

        // Pastikan 1 log setoran tercatat
        $this->assertDatabaseHas('pesantren_setoran_hafalans', [
            'siswa_id' => $this->siswaUnggulan->id,
            'surah_id' => 1,
            'total_ayat' => 7,
            'predikat' => 'mumtaz',
        ]);

        // Pastikan predikat tersimpan pada ayat
        $this->assertDatabaseHas('pesantren_hafalan_siswas', [
            'siswa_id' => $this->siswaUnggulan->id,
            'surah_id' => 1,
            'ayat_number' => 1,
            'predikat' => 'mumtaz',
        ]);
    }

    public function test_accidental_uncheck_protection(): void
    {
        $this->actingAs($this->adminUser);

        // Buat 1 ayat yang sudah dihafal di database
        PesantrenHafalanSiswa::create([
            'siswa_id' => $this->siswaUnggulan->id,
            'surah_id' => 1,
            'ayat_number' => 1,
            'tanggal_hafal' => now()->toDateString(),
            'status' => 'lancar',
        ]);

        $test = Livewire::test(HafalanInput::class)
            ->call('selectSiswa', $this->siswaUnggulan->id);

        // 1. Saat mode koreksi NONAKTIF, klik ayat hijau TIDAK boleh menghapus
        $test->set('modeKoreksi', false)
            ->call('toggleAyat', 1, 1);

        $this->assertDatabaseHas('pesantren_hafalan_siswas', [
            'siswa_id' => $this->siswaUnggulan->id,
            'surah_id' => 1,
            'ayat_number' => 1,
        ]);

        // 2. Saat mode koreksi AKTIF, klik ayat hijau baru menghapus
        $test->set('modeKoreksi', true)
            ->call('toggleAyat', 1, 1);

        $this->assertDatabaseMissing('pesantren_hafalan_siswas', [
            'siswa_id' => $this->siswaUnggulan->id,
            'surah_id' => 1,
            'ayat_number' => 1,
        ]);
    }

    public function test_autocomplete_student_search(): void
    {
        $this->actingAs($this->adminUser);

        Livewire::test(HafalanInput::class)
            // Default awal santri kosong
            ->assertSet('selectedSiswaId', null)
            ->assertSee('Belum Ada Santri yang Dipilih')
            // Ketik nama santri
            ->set('searchSiswa', 'Ahmad')
            ->assertSee('Ahmad Santri Unggulan')
            // Pilih santri dari dropdown
            ->call('selectSiswa', $this->siswaUnggulan->id)
            ->assertSet('selectedSiswaId', $this->siswaUnggulan->id)
            ->assertDontSee('Belum Ada Santri yang Dipilih')
            ->assertSee('grid-cols-5')
            ->assertSee('md:grid-cols-20')
            // Ganti / bersihkan santri
            ->call('clearSiswaSelection')
            ->assertSet('selectedSiswaId', null)
            ->assertSee('Belum Ada Santri yang Dipilih');
    }

    public function test_halaqoh_and_presensi(): void
    {
        $this->actingAs($this->adminUser);

        Livewire::test(HalaqohIndex::class)
            ->set('nama_halaqoh', 'Halaqoh A (Imam Bukhari)')
            ->set('jenis_kelamin', 'L')
            ->call('saveHalaqoh');

        $halaqoh = PesantrenHalaqoh::first();
        $this->assertNotNull($halaqoh);

        // Masukkan santri ke halaqoh
        Livewire::test(HalaqohIndex::class)
            ->call('openPlotting', $halaqoh->id)
            ->set('selectedSiswaId', $this->siswaUnggulan->id)
            ->call('addSiswaToHalaqoh');

        $this->assertDatabaseHas('pesantren_halaqoh_siswas', [
            'halaqoh_id' => $halaqoh->id,
            'siswa_id' => $this->siswaUnggulan->id,
        ]);

        // Simpan presensi
        Livewire::test(HalaqohIndex::class)
            ->set('selectedHalaqohId', $halaqoh->id)
            ->set('presensiTanggal', now()->toDateString())
            ->set('presensiWaktuSesi', 'subuh')
            ->set('attendanceMap.'.$this->siswaUnggulan->id, 'H')
            ->call('savePresensi');

        $this->assertDatabaseHas('pesantren_halaqoh_presensi_details', [
            'siswa_id' => $this->siswaUnggulan->id,
            'status' => 'H',
        ]);
    }

    public function test_halaqoh_plotting_autocomplete_two_chars_and_existing_member_guard(): void
    {
        $this->actingAs($this->adminUser);

        $programUng = Program::where('kode', 'UNG')->firstOrFail();
        $programReg = Program::firstOrCreate(
            ['kode' => 'REG'],
            ['nama' => 'Reguler', 'deskripsi' => 'Program Reguler', 'is_active' => true]
        );

        $siswaKedua = Siswa::create([
            'nama' => 'Ahmad Fulan Kedua',
            'nipd' => '88776655',
            'nisn' => '1122334455',
            'jk' => 'L',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $siswaReguler = Siswa::create([
            'nama' => 'Ahmad Reguler',
            'nipd' => '55443322',
            'nisn' => '5544332211',
            'jk' => 'L',
            'program_id' => $programReg->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $siswaPutri = Siswa::create([
            'nama' => 'Ahmada Putri Unggulan',
            'nipd' => '99112233',
            'nisn' => '9911223344',
            'jk' => 'P',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $halaqohA = PesantrenHalaqoh::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'nama_halaqoh' => 'Halaqoh A Putera',
            'jenis_kelamin' => 'L',
        ]);

        $halaqohB = PesantrenHalaqoh::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'nama_halaqoh' => 'Halaqoh B Putera',
            'jenis_kelamin' => 'L',
        ]);

        // Plotting siswaUnggulan ke Halaqoh B terlebih dahulu
        $halaqohB->siswas()->attach($this->siswaUnggulan->id);

        $component = Livewire::test(HalaqohIndex::class)
            ->call('openPlotting', $halaqohA->id)
            // Kurang dari 2 huruf belum menampilkan rekomendasi
            ->set('searchSiswa', 'A')
            ->assertSee('Ketik 1 huruf lagi untuk menampilkan rekomendasi santri')
            ->assertDontSee('Ahmad Fulan Kedua')
            // Minimal 2 huruf langsung menampilkan rekomendasi santri UNG Putra
            ->set('searchSiswa', 'Ah')
            ->assertSee('Ahmad Fulan Kedua')
            ->assertSee('+ Masukkan')
            // Santri yang sudah terdaftar di Halaqoh B tetap tampil dengan label penanda & non-klikable
            ->assertSee('Ahmad Santri Unggulan')
            ->assertSee('Sudah di Halaqoh B Putera')
            ->assertDontSeeHtml('wire:click="addSiswaToHalaqoh(' . $this->siswaUnggulan->id . ')"')
            // Santri reguler dan putri tidak muncul di halaqoh putra
            ->assertDontSee('Ahmad Reguler')
            ->assertDontSee('Ahmada Putri Unggulan');

        // Percobaan menambahkan santri yang sudah ada di Halaqoh B melalui backend harus ditolak
        $component->call('addSiswaToHalaqoh', $this->siswaUnggulan->id)
            ->assertSee('sudah terdaftar di Halaqoh B Putera dan tidak dapat dimasukkan ke halaqoh ini');

        $this->assertDatabaseMissing('pesantren_halaqoh_siswas', [
            'halaqoh_id' => $halaqohA->id,
            'siswa_id' => $this->siswaUnggulan->id,
        ]);

        // Klik langsung rekomendasi santri yang tersedia (Ahmad Fulan Kedua) -> langsung masuk halaqoh A
        $component->call('addSiswaToHalaqoh', $siswaKedua->id)
            ->assertSet('searchSiswa', '')
            ->assertSee('Ahmad Fulan Kedua berhasil dimasukkan ke Halaqoh A Putera');

        $this->assertDatabaseHas('pesantren_halaqoh_siswas', [
            'halaqoh_id' => $halaqohA->id,
            'siswa_id' => $siswaKedua->id,
        ]);

        // Saat diketik lagi, Ahmad Fulan Kedua muncul dengan label "Sudah di halaqoh ini" & tidak bisa diklik
        $component->set('searchSiswa', 'Fu')
            ->assertSee('Ahmad Fulan Kedua')
            ->assertSee('Sudah di halaqoh ini')
            ->assertDontSeeHtml('wire:click="addSiswaToHalaqoh(' . $siswaKedua->id . ')"');
    }

    public function test_rekap_and_leaderboard_rendering(): void
    {
        $this->actingAs($this->adminUser);

        Livewire::test(RekapHafalanIndex::class)
            ->assertSee('Leaderboard Hafalan')
            ->assertSee('Rekap Keseluruhan')
            ->assertSee('Laporan Hafalan Per Siswa');
    }

    public function test_portal_siswa_view_for_santri_unggulan(): void
    {
        $this->studentUser->givePermissionTo('portal_siswa.kepesantrenan.lihat');
        $this->actingAs($this->studentUser->fresh());

        Livewire::test(KepesantrenanSiswa::class)
            ->assertSee('Ahmad Santri Unggulan')
            ->assertSee('PROGRAM UNGGULAN KEPESANTRENAN')
            ->assertSee('Lembar Kontrol Hafalan Saya');
    }

    public function test_rekap_presensi_halaqoh_per_siswa_kamar_rayon(): void
    {
        $this->actingAs($this->adminUser);

        // Buat halaqoh & presensi
        $halaqoh = PesantrenHalaqoh::create([
            'nama_halaqoh' => 'Halaqoh Rekap Test',
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'jenis_kelamin' => 'L',
        ]);

        $presensi = PesantrenHalaqohPresensi::create([
            'halaqoh_id' => $halaqoh->id,
            'tanggal' => now()->toDateString(),
            'waktu_sesi' => 'Subuh',
            'created_by' => $this->adminUser->id,
        ]);

        PesantrenHalaqohPresensiDetail::create([
            'presensi_id' => $presensi->id,
            'siswa_id' => $this->siswaUnggulan->id,
            'status' => 'H',
            'catatan' => 'Hadir tepat waktu',
        ]);

        // Uji komponen HalaqohIndex pada tab rekap
        Livewire::test(HalaqohIndex::class)
            ->set('activeTab', 'rekap')
            ->assertSee('Filter Rekapitulasi Presensi Halaqoh')
            ->assertSee('1. Rekap Per Santri')
            ->assertSee('2. Rekap Per Kamar')
            ->assertSee('3. Rekap Per Rayon')
            ->assertSee('Ahmad Santri Unggulan')
            // Uji filter preset tanggal
            ->call('setDatePreset', 'today')
            ->assertSet('rekapTanggalMulai', now()->toDateString())
            ->assertSet('rekapTanggalSelesai', now()->toDateString())
            // Uji sub-tab kamar
            ->set('rekapSubTab', 'kamar')
            ->assertSee('Tabel Rekapitulasi Presensi Halaqoh Per Kamar / Asrama')
            // Uji sub-tab rayon
            ->set('rekapSubTab', 'rayon')
            ->assertSee('Tabel Rekapitulasi Presensi Halaqoh Per Rayon')
            // Uji modal detail siswa
            ->call('openDetailSiswa', $this->siswaUnggulan->id)
            ->assertSet('showDetailModal', true)
            ->assertSee('Riwayat Detail Presensi Santri')
            ->assertSee('Hadir tepat waktu')
            ->call('closeDetailSiswa')
            ->assertSet('showDetailModal', false);
    }

    public function test_absensi_kajian_labels_sessions_and_terlambat_status(): void
    {
        $this->actingAs($this->adminUser);

        $module = require app_path('Modules/Kepesantrenan/module.php');
        $halaqohMenu = collect($module['menu'])->firstWhere('route', 'pesantren.halaqoh');
        $this->assertEquals('Absensi Kajian', $halaqohMenu['label']);

        $programUng = Program::where('kode', 'UNG')->firstOrFail();
        $siswaKedua = Siswa::create([
            'nama' => 'Zaid Santri Terlambat',
            'nipd' => '77665544',
            'nisn' => '7766554433',
            'jk' => 'L',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $halaqoh = PesantrenHalaqoh::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'nama_halaqoh' => 'Halaqoh Kajian Malam',
            'jenis_kelamin' => 'L',
        ]);
        $halaqoh->siswas()->attach([$this->siswaUnggulan->id, $siswaKedua->id]);

        $component = Livewire::test(HalaqohIndex::class)
            ->assertSee('Absensi Kajian Santri')
            ->assertSee('Absensi Kajian')
            ->assertSee('1. Input Absensi Kajian')
            ->assertSee('3. Rekap Absensi Kajian')
            ->assertSet('presensiWaktuSesi', 'subuh')
            ->assertSee("Ba'da Subuh")
            ->assertSee("Jum'at Malam")
            ->assertSee('Sabtu Sore')
            ->assertSee('Sabtu Malam')
            ->assertSee('Kajian Tambahan')
            ->assertDontSee('Tahajud')
            ->assertDontSee("Ba'da Magrib")
            ->assertDontSee("Ba'da Isya")
            ->set('selectedHalaqohId', $halaqoh->id)
            ->set('presensiTanggal', now()->toDateString())
            ->set('presensiWaktuSesi', 'jumat_malam')
            ->assertSee('Hadir')
            ->assertSee('Terlambat')
            ->assertSee('Izin')
            ->assertSee('Sakit')
            ->assertSee('Alpa')
            ->set('attendanceMap.' . $this->siswaUnggulan->id, 'T')
            ->set('attendanceMap.' . $siswaKedua->id, 'A')
            ->call('savePresensi')
            ->assertSee('Absensi kajian berhasil disimpan.');

        $this->assertDatabaseHas('pesantren_halaqoh_presensis', [
            'halaqoh_id' => $halaqoh->id,
            'waktu_sesi' => 'jumat_malam',
        ]);
        $this->assertDatabaseHas('pesantren_halaqoh_presensi_details', [
            'siswa_id' => $this->siswaUnggulan->id,
            'status' => 'T',
        ]);
        $this->assertDatabaseHas('pesantren_halaqoh_presensi_details', [
            'siswa_id' => $siswaKedua->id,
            'status' => 'A',
        ]);

        // Tambah 1 sesi Sabtu Sore dengan status H -> (1 H + 1 T) / 4 = 50%
        $component->set('presensiWaktuSesi', 'sabtu_sore')
            ->set('attendanceMap.' . $this->siswaUnggulan->id, 'H')
            ->set('attendanceMap.' . $siswaKedua->id, 'A')
            ->call('savePresensi');

        $component->set('activeTab', 'rekap')
            ->assertSee('50%')
            ->assertSee('Total Terlambat (T)')
            ->assertSee('Total Alpa (A)')
            ->set('rekapWaktuSesi', 'jumat_malam')
            ->call('openDetailSiswa', $this->siswaUnggulan->id)
            ->assertSee("Jum'at Malam")
            ->assertSee('Terlambat');
    }

    public function test_export_csv_halaqoh_returns_expected_columns_order_and_respects_permission(): void
    {
        $this->actingAs($this->studentUser)
            ->get(route('pesantren.halaqoh.export-csv'))
            ->assertForbidden();

        $jurusan = Jurusan::firstOrCreate(['kode' => 'PPLG'], ['nama' => 'PPLG', 'is_active' => true]);
        $rombel = Rombel::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'jurusan_id' => $jurusan->id,
            'nama' => 'X PPLG 1',
            'tingkat' => 'X',
        ]);
        $rayon = Rayon::create(['nama' => 'Alik 1']);
        $program = Program::where('kode', 'UNG')->firstOrFail();

        $this->siswaUnggulan->update([
            'nipd' => '1260001',
            'jk' => 'L',
            'rombel_id' => $rombel->id,
            'rayon_id' => $rayon->id,
            'program_id' => $program->id,
        ]);

        $siswaKedua = Siswa::create([
            'nama' => 'Zainab Akhwat',
            'nipd' => '1260002',
            'nisn' => '0099887766',
            'jk' => 'P',
            'rombel_id' => $rombel->id,
            'rayon_id' => $rayon->id,
            'program_id' => $program->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $halaqohB = PesantrenHalaqoh::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'nama_halaqoh' => 'Halaqoh B',
            'jenis_kelamin' => 'L',
        ]);
        $halaqohB->siswas()->attach([$this->siswaUnggulan->id]);

        $halaqohA = PesantrenHalaqoh::create([
            'tahun_ajaran_id' => $this->tahunAjaran->id,
            'nama_halaqoh' => 'Halaqoh A',
            'jenis_kelamin' => 'P',
        ]);
        $halaqohA->siswas()->attach([$siswaKedua->id]);

        $this->actingAs($this->adminUser)
            ->get(route('pesantren.halaqoh'))
            ->assertOk()
            ->assertSee('Export CSV Halaqoh');

        $res = $this->actingAs($this->adminUser)
            ->get(route('pesantren.halaqoh.export-csv'));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(array_map('trim', explode("\n", substr($csv, 3)))));
        $this->assertCount(3, $lines);
        $this->assertSame(['NIS', 'Nama', 'JK', 'Rombel', 'Rayon', 'Program', 'Halaqoh'], str_getcsv($lines[0], ',', '"', ''));

        $row1 = str_getcsv($lines[1], ',', '"', '');
        $row2 = str_getcsv($lines[2], ',', '"', '');
        $this->assertSame(['1260002', 'Zainab Akhwat', 'P', 'X PPLG 1', 'Alik 1', $program->nama, 'Halaqoh A'], $row1);
        $this->assertSame(['1260001', $this->siswaUnggulan->nama, 'L', 'X PPLG 1', 'Alik 1', $program->nama, 'Halaqoh B'], $row2);

        // Filter by halaqoh_id
        $filtered = $this->actingAs($this->adminUser)
            ->get(route('pesantren.halaqoh.export-csv', ['halaqoh_id' => $halaqohB->id]));
        $filtered->assertOk();
        $fLines = array_values(array_filter(array_map('trim', explode("\n", substr($filtered->streamedContent(), 3)))));
        $this->assertCount(2, $fLines);
        $this->assertSame('Halaqoh B', str_getcsv($fLines[1], ',', '"', '')[6]);
    }
}
