<?php

namespace Tests\Feature\Pkl;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Pkl\Livewire\PklDudiMouIndex;
use App\Modules\Pkl\Livewire\PklMasterIndex;
use App\Modules\Pkl\Livewire\PklPenempatanIndex;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Services\PklDudiMouExcelService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PklDudiMouTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $viewer;
    protected User $noPerm;
    protected Jurusan $tjkt;
    protected Jurusan $pplg;
    protected Jurusan $htl;
    protected Jurusan $pmn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);

        foreach (['pkl.lihat', 'pkl.kelola', 'pkl.nilai', 'pkl.cetak'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->admin = User::factory()->create([
            'username' => 'admin_dudi_mou',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole('Super Admin');

        $this->viewer = User::factory()->create([
            'username' => 'viewer_dudi_mou',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->viewer->givePermissionTo('pkl.lihat');

        $this->noPerm = User::factory()->create([
            'username' => 'noperm_dudi_mou',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->tjkt = Jurusan::firstOrCreate(['kode' => 'TJKT'], ['nama' => 'Teknik Jaringan Komputer dan Telekomunikasi', 'is_active' => true]);
        $this->pplg = Jurusan::firstOrCreate(['kode' => 'PPLG'], ['nama' => 'Pengembangan Perangkat Lunak dan Gim', 'is_active' => true]);
        $this->htl = Jurusan::firstOrCreate(['kode' => 'HTL'], ['nama' => 'Perhotelan', 'is_active' => true]);
        $this->pmn = Jurusan::firstOrCreate(['kode' => 'PMN'], ['nama' => 'Pemasaran', 'is_active' => true]);
    }

    public function test_permissions_and_redirect_from_legacy_master_dudi_tab(): void
    {
        $this->actingAs($this->noPerm)->get(route('pkl.dudi-mou'))->assertStatus(403);
        $this->actingAs($this->viewer)->get(route('pkl.dudi-mou'))->assertStatus(200)->assertSee('Data DUDI / MoU');
        $this->actingAs($this->viewer)->get(route('pkl.dudi-mou.template-excel'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('pkl.dudi-mou.template-excel'))->assertStatus(200);

        $this->actingAs($this->viewer);
        Livewire::test(PklDudiMouIndex::class)
            ->call('openCreateModal')
            ->assertStatus(403);

        // Redirect akses lama /pkl/master?activeTab=dudi -> /pkl/dudi-mou
        $this->actingAs($this->admin)
            ->get(route('pkl.master', ['activeTab' => 'dudi']))
            ->assertRedirect(route('pkl.dudi-mou'));

        // Pastikan tab DU/DI sudah tidak ada pada PklMasterIndex
        $this->actingAs($this->admin);
        Livewire::test(PklMasterIndex::class)
            ->assertSee('Master Periode & TP PKL')
            ->assertSee('Kelola DUDI / MoU')
            ->assertDontSee('Mitra DU/DI');
    }

    public function test_crud_dudi_mou_with_all_headers_and_delete_protection(): void
    {
        $this->actingAs($this->admin);
        $currentYear = (int) now()->year;

        Livewire::test(PklDudiMouIndex::class)
            ->call('openCreateModal')
            ->set('nama', 'PT Solusi Teknologi Garut')
            ->set('ruangLingkup', ['penyelarasan_kurikulum', 'pkl_magang', 'sertifikasi_ukk'])
            ->set('jurusanIds', [$this->tjkt->id, $this->pplg->id])
            ->set('alamat', 'Jl. Otista No. 100, Garut')
            ->set('kota', 'Garut')
            ->set('namaPic', 'Budi Santoso')
            ->set('jabatanPic', 'HRD Manager')
            ->set('kontakPic', '081234567890')
            ->set('tahunPertamaMou', $currentYear - 2)
            ->set('tanggalMou', ($currentYear - 1) . '-07-01')
            ->set('tahunHabisMou', $currentYear + 2)
            ->call('saveDudi')
            ->assertHasNoErrors();

        $dudi = PklDudi::with('jurusans')->where('nama', 'PT Solusi Teknologi Garut')->firstOrFail();
        $this->assertSame(['penyelarasan_kurikulum', 'pkl_magang', 'sertifikasi_ukk'], $dudi->ruang_lingkup);
        $this->assertSame(['TJKT', 'PPLG'], $dudi->jurusans->pluck('kode')->all());
        $this->assertSame('Jl. Otista No. 100, Garut', $dudi->alamat);
        $this->assertSame('Garut', $dudi->kota);
        $this->assertSame('Budi Santoso', $dudi->kontak_nama);
        $this->assertSame('HRD Manager', $dudi->pic_jabatan);
        $this->assertSame('081234567890', $dudi->kontak_telepon);
        $this->assertSame($currentYear - 2, $dudi->tahun_pertama_mou);
        $this->assertSame(($currentYear - 1) . '-07-01', $dudi->tanggal_mou->format('Y-m-d'));
        $this->assertSame($currentYear + 2, $dudi->tahun_habis_mou);
        $this->assertSame('aktif', $dudi->mou_status);

        // Edit data
        Livewire::test(PklDudiMouIndex::class)
            ->call('editDudi', $dudi->id)
            ->set('jabatanPic', 'Direktur Operasional')
            ->set('jurusanIds', [$this->pplg->id])
            ->call('saveDudi')
            ->assertHasNoErrors();

        $dudi->refresh()->load('jurusans');
        $this->assertSame('Direktur Operasional', $dudi->pic_jabatan);
        $this->assertSame(['PPLG'], $dudi->jurusans->pluck('kode')->all());

        // Validasi tahun_habis_mou < tahun_pertama_mou ditolak
        Livewire::test(PklDudiMouIndex::class)
            ->call('editDudi', $dudi->id)
            ->set('tahunPertamaMou', 2026)
            ->set('tahunHabisMou', 2024)
            ->call('saveDudi')
            ->assertHasErrors(['tahunHabisMou']);

        // Proteksi hapus jika masih punya penempatan siswa PKL
        $ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $sem = Semester::create(['tahun_ajaran_id' => $ta->id, 'semester' => 'ganjil', 'is_active' => true]);
        $rombel = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $this->pplg->id,
            'tingkat' => 'XII',
            'nomor_urut' => 1,
            'nama' => 'XII PPLG 1',
        ]);
        $siswa = Siswa::create([
            'nama' => 'Siswa Uji PKL',
            'nisn' => '1234567890',
            'nipd' => '12345678',
            'jk' => 'L',
            'rombel_id' => $rombel->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
        $penempatan = PklPenempatan::create([
            'semester_id' => $sem->id,
            'siswa_id' => $siswa->id,
            'pkl_dudi_id' => $dudi->id,
            'status' => 'aktif',
        ]);

        Livewire::test(PklDudiMouIndex::class)->call('deleteDudi', $dudi->id);
        $this->assertDatabaseHas('pkl_dudis', ['id' => $dudi->id]);

        // Setelah penempatan dihapus, DUDI dapat dihapus
        $penempatan->delete();
        Livewire::test(PklDudiMouIndex::class)->call('deleteDudi', $dudi->id);
        $this->assertDatabaseMissing('pkl_dudis', ['id' => $dudi->id]);
    }

    public function test_mou_status_calculation_and_filters(): void
    {
        $this->actingAs($this->admin);
        $y = (int) now()->year;

        $aktif = PklDudi::create([
            'nama' => 'PT MoU Aktif',
            'ruang_lingkup' => ['pkl_magang', 'rekrutmen'],
            'tahun_habis_mou' => $y + 2,
            'is_active' => true,
        ]);
        $aktif->jurusans()->sync([$this->pplg->id]);

        $akanHabis = PklDudi::create([
            'nama' => 'PT MoU Akan Habis',
            'ruang_lingkup' => ['guru_tamu'],
            'tahun_habis_mou' => $y,
            'is_active' => true,
        ]);
        $akanHabis->jurusans()->sync([$this->htl->id]);

        $kadaluarsa = PklDudi::create([
            'nama' => 'PT MoU Kadaluarsa',
            'tahun_habis_mou' => $y - 1,
            'is_active' => true,
        ]);

        $tercatat = PklDudi::create([
            'nama' => 'PT MoU Tanpa Batas',
            'tahun_pertama_mou' => 2021,
            'is_active' => true,
        ]);

        $belum = PklDudi::create([
            'nama' => 'PT Belum MoU',
            'is_active' => true,
        ]);

        $this->assertSame('aktif', $aktif->mou_status);
        $this->assertSame('akan_habis', $akanHabis->mou_status);
        $this->assertSame('kadaluarsa', $kadaluarsa->mou_status);
        $this->assertSame('tercatat', $tercatat->mou_status);
        $this->assertSame('belum_mou', $belum->mou_status);

        Livewire::test(PklDudiMouIndex::class)
            ->set('filterMouStatus', 'akan_habis')
            ->assertSee('PT MoU Akan Habis')
            ->assertDontSee('PT MoU Aktif')
            ->set('filterMouStatus', 'kadaluarsa')
            ->assertSee('PT MoU Kadaluarsa')
            ->assertDontSee('PT MoU Akan Habis')
            ->set('filterMouStatus', 'belum_mou')
            ->assertSee('PT Belum MoU')
            ->set('filterMouStatus', 'mou_aktif_all')
            ->assertSee('PT MoU Aktif')
            ->assertSee('PT MoU Tanpa Batas')
            ->assertDontSee('PT Belum MoU');

        Livewire::test(PklDudiMouIndex::class)
            ->set('filterJurusanId', $this->pplg->id)
            ->assertSee('PT MoU Aktif')
            ->assertDontSee('PT MoU Akan Habis');

        Livewire::test(PklDudiMouIndex::class)
            ->set('filterRuangLingkup', 'rekrutmen')
            ->assertSee('PT MoU Aktif')
            ->assertDontSee('PT MoU Akan Habis');
    }

    public function test_excel_template_export_and_import_roundtrip(): void
    {
        $service = app(PklDudiMouExcelService::class);

        // 1. Cek header template tepat 10 kolom + Sheet Panduan
        $tpl = $service->buildTemplateSpreadsheet();
        $tplHeaders = $tpl->getSheet(0)->toArray()[0];
        $this->assertSame(PklDudiMouExcelService::columns(), $tplHeaders);
        $this->assertSame('Panduan', $tpl->getSheet(1)->getTitle());

        // 2. Siapkan 1 data eksisting untuk skenario UPDATE saat impor
        $existing = PklDudi::create([
            'nama' => 'PT Eksisting Update',
            'kota' => 'Garut',
            'alamat' => 'Alamat Lama',
            'is_active' => true,
        ]);

        $tmpFile = tempnam(sys_get_temp_dir(), 'dudi_mou_') . '.xlsx';
        $sheet = $tpl->getSheet(0);
        // Baris 2: data baru
        $sheet->fromArray([
            'PT Baru Impor Excel',
            'Penyelarasan kurikulum berbasis kompetensi sesuai kebutuhan DUDIKA; Sertifikasi dan Uji Kompetensi',
            'TJKT, PMN',
            'Jl. Merdeka No. 1',
            'Rina Wijaya',
            'Manajer HR',
            '082211112222',
            2022,
            '2025-08-15',
            2028,
        ], null, 'A2');
        // Baris 3: update data eksisting
        $sheet->fromArray([
            'pt eksisting update',
            'PKL',
            'HTL',
            '',
            'Pak Agus',
            'General Manager',
            '081399990000',
            2020,
            '10/01/2026',
            2029,
        ], null, 'A3');
        (new Xlsx($tpl))->save($tmpFile);

        $preview = $service->previewImport($tmpFile);
        $this->assertEmpty($preview['errors']);
        $this->assertSame(2, $preview['summary']['total']);
        $this->assertSame(1, $preview['summary']['new']);
        $this->assertSame(1, $preview['summary']['update']);

        $result = $service->commitImport($preview['rows']);
        $this->assertSame(['created' => 1, 'updated' => 1], $result);

        $created = PklDudi::with('jurusans')->where('nama', 'PT Baru Impor Excel')->firstOrFail();
        $this->assertSame(['penyelarasan_kurikulum', 'sertifikasi_ukk'], $created->ruang_lingkup);
        $this->assertSame(['TJKT', 'PMN'], $created->jurusans->pluck('kode')->all());
        $this->assertSame('082211112222', $created->kontak_telepon);
        $this->assertSame(2022, $created->tahun_pertama_mou);
        $this->assertSame('2025-08-15', $created->tanggal_mou->format('Y-m-d'));
        $this->assertSame(2028, $created->tahun_habis_mou);

        $existing->refresh()->load('jurusans');
        // Alamat lama tidak tertimpa karena sel Excel kosong
        $this->assertSame('Alamat Lama', $existing->alamat);
        $this->assertSame(['pkl_magang'], $existing->ruang_lingkup);
        $this->assertSame(['HTL'], $existing->jurusans->pluck('kode')->all());
        $this->assertSame('2026-01-10', $existing->tanggal_mou->format('Y-m-d'));

        // 3. Export Excel route
        $this->actingAs($this->viewer);
        $exportResp = $this->get(route('pkl.dudi-mou.export-excel'));
        $exportResp->assertStatus(200);
        $exportResp->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $exported = $service->buildExportSpreadsheet(PklDudi::with('jurusans')->orderBy('nama')->get());
        $this->assertSame(PklDudiMouExcelService::columns(), $exported->getSheet(0)->toArray()[0]);
        $this->assertSame('PT Baru Impor Excel', $exported->getSheet(0)->getCell('A2')->getValue());

        @unlink($tmpFile);
    }

    public function test_legacy_parsing_helpers_and_penempatan_dropdown_enrichment(): void
    {
        $this->assertSame(
            ['penyelarasan_kurikulum', 'pkl_magang'],
            PklDudi::parseRuangLingkupFromText('PPLG, PMN, TJKT, HTL • PKL, Sinkronisasi kurikulum • MoU: Masih Berlaku (2014)')
        );
        $this->assertSame(
            ['guru_tamu', 'pkl_magang'],
            PklDudi::parseRuangLingkupFromText('PMN, TJKT • PKL, Guru tamu • MoU: Masih Berlaku (2019)')
        );
        $this->assertSame(
            ['sarana_prasarana'],
            PklDudi::parseRuangLingkupFromText('PMN • Teaching Factory • MoU: Masih Berlaku')
        );

        $this->assertSame(2019, PklDudi::parseTahunPertamaMouFromLegacyText('PMN, TJKT • PKL, Guru tamu • MoU: Masih Berlaku (2019)'));
        $this->assertNull(PklDudi::parseTahunPertamaMouFromLegacyText('PMN • MoU: Belum MoU (2019)'));
        $this->assertNull(PklDudi::parseTahunPertamaMouFromLegacyText('PMN • MoU: Masih Berlaku (202)'));

        $ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $sem = Semester::create(['tahun_ajaran_id' => $ta->id, 'semester' => 'ganjil', 'is_active' => true]);
        $dudi = PklDudi::create([
            'nama' => 'PT Dropdown Info',
            'kota' => 'Bandung',
            'tahun_habis_mou' => (int) now()->year + 1,
            'is_active' => true,
        ]);
        $dudi->jurusans()->sync([$this->tjkt->id]);

        $this->actingAs($this->admin);
        Livewire::test(PklPenempatanIndex::class)
            ->set('selectedSemesterId', $sem->id)
            ->call('openAssignModal')
            ->assertSee('PT Dropdown Info (Bandung) [TJKT]')
            ->assertSee('MoU: Aktif');
    }
}
