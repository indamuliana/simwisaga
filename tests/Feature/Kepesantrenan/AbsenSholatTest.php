<?php

namespace Tests\Feature\Kepesantrenan;

use App\Core\Support\PermissionSync;
use App\Models\User;
use App\Modules\Akademik\Models\Program;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kepesantrenan\Livewire\AbsenSholatIndex;
use App\Modules\Kepesantrenan\Models\PesantrenKamar;
use App\Modules\Kepesantrenan\Models\PesantrenSholatPresensi;
use App\Modules\Kepesantrenan\Models\PesantrenSholatPresensiDetail;
use App\Modules\Kesiswaan\Models\Siswa;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AbsenSholatTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guruNoPerm;
    protected TahunAjaran $ta;
    protected PesantrenKamar $kamarPutra;
    protected Siswa $santriKamar;
    protected Siswa $santriTanpaKamar;
    protected Siswa $santriPutri;
    protected Siswa $siswaReguler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        PermissionSync::run();

        $this->ta = TahunAjaran::create([
            'nama' => '2026/2027',
            'is_active' => true,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
        ]);

        $programUng = Program::firstOrCreate(
            ['kode' => 'UNG'],
            ['nama' => 'Unggulan', 'deskripsi' => 'Program Unggulan', 'is_active' => true]
        );
        $programReg = Program::firstOrCreate(
            ['kode' => 'REG'],
            ['nama' => 'Reguler', 'deskripsi' => 'Program Reguler', 'is_active' => true]
        );

        $this->admin = User::factory()->create([
            'username' => 'admin_sholat',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole(User::SUPER_ADMIN_ROLE);

        $this->guruNoPerm = User::factory()->create([
            'username' => 'guru_tanpa_sholat',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->guruNoPerm->assignRole('Guru');

        $this->kamarPutra = PesantrenKamar::create([
            'tahun_ajaran_id' => $this->ta->id,
            'nama_kamar' => 'Kamar Guntur 1',
            'gedung' => 'Putra A',
            'jenis_kelamin' => 'L',
            'kapasitas' => 10,
        ]);

        $this->santriKamar = Siswa::create([
            'nama' => 'Ahmad Kamar Guntur',
            'nipd' => '260001',
            'nisn' => '0011223301',
            'jk' => 'L',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
        $this->kamarPutra->siswas()->attach($this->santriKamar->id, ['peran' => 'anggota']);

        $this->santriTanpaKamar = Siswa::create([
            'nama' => 'Budi Tanpa Kamar',
            'nipd' => '260002',
            'nisn' => '0011223302',
            'jk' => 'L',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->santriPutri = Siswa::create([
            'nama' => 'Aisyah Putri Unggulan',
            'nipd' => '260003',
            'nisn' => '0011223303',
            'jk' => 'P',
            'program_id' => $programUng->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);

        $this->siswaReguler = Siswa::create([
            'nama' => 'Rudi Siswa Reguler',
            'nipd' => '260004',
            'nisn' => '0011223304',
            'jk' => 'L',
            'program_id' => $programReg->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    public function test_route_requires_permission_and_defaults_to_today_tahajud_and_all_unggulan_students(): void
    {
        $this->actingAs($this->guruNoPerm)
            ->get(route('pesantren.sholat'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('pesantren.sholat'))
            ->assertOk()
            ->assertSee('Absen Sholat Santri')
            ->assertSee('Tahajud')
            ->assertSee('Magrib')
            ->assertSee('Isya');

        Livewire::actingAs($this->admin)
            ->test(AbsenSholatIndex::class)
            ->assertSet('tanggal', now()->toDateString())
            ->assertSet('waktuSholat', 'tahajud')
            ->assertSet('filterKamar', '')
            // Semua santri UNG tampil secara default, status kosong
            ->assertSee('Ahmad Kamar Guntur')
            ->assertSee('Budi Tanpa Kamar')
            ->assertSee('Aisyah Putri Unggulan')
            ->assertSee('Belum Diabsen: 3')
            // Siswa reguler tidak tampil
            ->assertDontSee('Rudi Siswa Reguler');
    }

    public function test_filters_by_kamar_gender_and_search_preserve_staged_changes(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(AbsenSholatIndex::class)
            // Tandai santri tanpa kamar Sakit terlebih dahulu
            ->call('setStatus', $this->santriTanpaKamar->id, 'S')
            // Filter kamar spesifik -> hanya santriKamar yang tampil
            ->set('filterKamar', (string) $this->kamarPutra->id)
            ->assertSee('Ahmad Kamar Guntur')
            ->assertDontSee('Budi Tanpa Kamar')
            ->assertDontSee('Aisyah Putri Unggulan')
            // Klik Hadir Semua hanya menandai santri yang tampil di Kamar Guntur 1
            ->call('hadirSemua')
            // Filter Belum Masuk Kamar
            ->set('filterKamar', 'none')
            ->assertDontSee('Ahmad Kamar Guntur')
            ->assertSee('Budi Tanpa Kamar')
            ->assertSee('Aisyah Putri Unggulan')
            // Filter Gender Putri
            ->set('filterGender', 'P')
            ->assertDontSee('Budi Tanpa Kamar')
            ->assertSee('Aisyah Putri Unggulan')
            // Cari nama
            ->set('filterKamar', '')
            ->set('filterGender', '')
            ->set('search', 'Aisyah')
            ->assertSee('Aisyah Putri Unggulan')
            ->assertDontSee('Ahmad Kamar Guntur')
            // Perubahan yang ditandai sebelumnya tetap terjaga & ikut tersimpan
            ->call('setStatus', $this->santriPutri->id, 'T')
            ->call('save');

        $presensi = PesantrenSholatPresensi::whereDate('tanggal', now()->toDateString())
            ->where('waktu_sholat', 'tahajud')
            ->firstOrFail();

        $this->assertDatabaseHas('pesantren_sholat_presensi_details', [
            'presensi_id' => $presensi->id,
            'siswa_id' => $this->santriKamar->id,
            'status' => 'H',
        ]);
        $this->assertDatabaseHas('pesantren_sholat_presensi_details', [
            'presensi_id' => $presensi->id,
            'siswa_id' => $this->santriTanpaKamar->id,
            'status' => 'S',
        ]);
        $this->assertDatabaseHas('pesantren_sholat_presensi_details', [
            'presensi_id' => $presensi->id,
            'siswa_id' => $this->santriPutri->id,
            'status' => 'T',
        ]);

        // Pastikan Hadir Semua tidak menimpa status Sakit / Terlambat yang sudah terisi
        $component->set('search', '')
            ->call('hadirSemua');
        $this->assertEquals('S', $component->get('absensiMap')[$this->santriTanpaKamar->id]);
        $this->assertEquals('T', $component->get('absensiMap')[$this->santriPutri->id]);
    }

    public function test_reset_status_and_save_past_date_and_rekap_aggregation(): void
    {
        $yesterday = now()->subDay()->toDateString();

        $component = Livewire::actingAs($this->admin)
            ->test(AbsenSholatIndex::class)
            ->set('tanggal', $yesterday)
            ->set('waktuSholat', 'maghrib')
            ->call('setStatus', $this->santriKamar->id, 'H')
            ->call('setStatus', $this->santriTanpaKamar->id, 'T')
            ->call('setStatus', $this->santriPutri->id, 'A')
            ->set('absensiNotes.' . $this->santriPutri->id, 'Tidak ke masjid')
            ->call('save');

        $presensiMaghrib = PesantrenSholatPresensi::whereDate('tanggal', $yesterday)
            ->where('waktu_sholat', 'maghrib')
            ->firstOrFail();

        // Reset status santriTanpaKamar -> save harus menghapus baris detailnya
        $component->call('resetStatus', $this->santriTanpaKamar->id)
            ->call('save');

        $this->assertDatabaseMissing('pesantren_sholat_presensi_details', [
            'presensi_id' => $presensiMaghrib->id,
            'siswa_id' => $this->santriTanpaKamar->id,
        ]);

        // Simpan 1 sesi Isya lagi (1 H, 1 T, 1 I) -> total records: Magrib (1 H, 1 A) + Isya (1 H, 1 T, 1 I) = 5 (2 H + 1 T = 60%)
        $component->set('waktuSholat', 'isya')
            ->call('setStatus', $this->santriKamar->id, 'H')
            ->call('setStatus', $this->santriTanpaKamar->id, 'T')
            ->call('setStatus', $this->santriPutri->id, 'I')
            ->call('save');

        // Cek Tab Rekap & Modal Detail
        $component->set('activeTab', 'rekap')
            ->set('rekapTanggalMulai', $yesterday)
            ->set('rekapTanggalSelesai', now()->toDateString())
            ->assertSee('Filter Rekapitulasi Absen Sholat')
            ->assertSee('60%')
            ->call('openDetailSiswa', $this->santriPutri->id)
            ->assertSet('showDetailModal', true)
            ->assertSee('Magrib')
            ->assertSee('Isya')
            ->assertSee('Alpa')
            ->assertSee('Izin')
            ->assertSee('Tidak ke masjid')
            ->set('rekapSubTab', 'kamar')
            ->assertSee('Kamar Guntur 1');
    }

    public function test_input_permission_enforced_for_view_only_user(): void
    {
        $viewOnlyUser = User::factory()->create([
            'username' => 'pengamat_sholat',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $viewOnlyUser->givePermissionTo('pesantren.sholat.lihat');

        Livewire::actingAs($viewOnlyUser)
            ->test(AbsenSholatIndex::class)
            ->assertOk()
            ->assertDontSee('Simpan Absen Sholat')
            ->call('hadirSemua')
            ->assertForbidden();
    }
}
