<?php

namespace Tests\Feature\Prestasi;

use App\Core\Support\PermissionSync;
use App\Models\User;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Prestasi\Livewire\PrestasiSiswaIndex;
use App\Modules\Prestasi\Models\Prestasi;
use Database\Seeders\AkademikInitialSeeder;
use Database\Seeders\PrestasiPermissionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrestasiSiswaPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected User $guru;
    protected User $guruViewOnly;
    protected Siswa $siswa;
    protected TahunAjaran $ta;
    protected Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
        $this->seed(AkademikInitialSeeder::class);
        PermissionSync::run();
        $this->seed(PrestasiPermissionSeeder::class);

        $this->ta = TahunAjaran::where('is_active', true)->firstOrFail();
        $this->semester = Semester::where('tahun_ajaran_id', $this->ta->id)->firstOrFail();

        $this->guru = User::factory()->create([
            'username' => 'guru_prestasi_test',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->guru->assignRole('Guru');

        $this->guruViewOnly = User::factory()->create([
            'username' => 'kepsek_view_only',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->guruViewOnly->assignRole('Kepala Sekolah');

        $this->siswa = Siswa::create([
            'nama' => 'Siswa Berprestasi Test',
            'nipd' => '250001',
            'nisn' => '0099887766',
            'jk' => 'L',
            'is_active' => true,
        ]);
    }

    public function test_akun_guru_dapat_menambah_dan_mengedit_prestasi_siswa(): void
    {
        $component = Livewire::actingAs($this->guru, 'web')
            ->test(PrestasiSiswaIndex::class)
            ->call('openCreateModal')
            ->set('tahunAjaranId', $this->ta->id)
            ->set('semesterId', $this->semester->id)
            ->set('namaPrestasi', 'Juara Lomba LKS IT Software')
            ->set('penyelenggaraNama', 'Dinas Pendidikan Provinsi')
            ->set('peringkat', 'Juara 1')
            ->set('selectedSiswaIds', [[
                'siswa_id' => $this->siswa->id,
                'nama' => $this->siswa->nama,
                'peran' => 'ketua',
            ]])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Data prestasi siswa berhasil disimpan');

        $prestasi = Prestasi::where('nama_prestasi', 'Juara Lomba LKS IT Software')->firstOrFail();

        $component->call('openEditModal', $prestasi->id)
            ->set('namaPrestasi', 'Juara Lomba LKS IT Software Nasional')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Data prestasi siswa berhasil disimpan');

        $this->assertDatabaseHas('prestasis', [
            'id' => $prestasi->id,
            'nama_prestasi' => 'Juara Lomba LKS IT Software Nasional',
        ]);
    }

    public function test_akun_tanpa_hak_tambah_edit_hapus_tetap_ditolak(): void
    {
        $prestasi = Prestasi::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester_id' => $this->semester->id,
            'tipe_peserta' => 'individu',
            'kategori' => 'non_akademik',
            'penyelenggara_lingkup' => 'luar_sekolah',
            'penyelenggara_nama' => 'Panitia Test',
            'nama_prestasi' => 'Lomba Awal',
            'tingkat' => 'kabupaten_kota',
            'peringkat' => 'Juara 2',
            'tanggal_perolehan' => now()->toDateString(),
            'status_verifikasi' => 'approved',
        ]);

        // Kepala Sekolah hanya memiliki prestasi.lihat & prestasi.export -> save & delete harus 403
        Livewire::actingAs($this->guruViewOnly, 'web')
            ->test(PrestasiSiswaIndex::class)
            ->call('save')
            ->assertForbidden();

        Livewire::actingAs($this->guru, 'web')
            ->test(PrestasiSiswaIndex::class)
            ->call('delete', $prestasi->id)
            ->assertForbidden();

        // Jika Guru diberi permission prestasi.hapus -> delete berhasil
        $this->guru->givePermissionTo('prestasi.hapus');
        Livewire::actingAs($this->guru, 'web')
            ->test(PrestasiSiswaIndex::class)
            ->call('delete', $prestasi->id)
            ->assertSee('Data prestasi berhasil dihapus.');

        $this->assertDatabaseMissing('prestasis', ['id' => $prestasi->id]);
    }
}
