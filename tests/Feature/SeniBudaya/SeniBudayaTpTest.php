<?php

namespace Tests\Feature\SeniBudaya;

use App\Models\User;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Rapor\Services\RaporScoreService;
use App\Modules\SeniBudaya\Livewire\SeniBudayaPenilaian;
use App\Modules\SeniBudaya\Livewire\SeniBudayaTpIndex;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use App\Modules\SeniBudaya\Services\SeniBudayaService;
use App\Modules\SeniBudaya\Services\SeniBudayaTpBankService;
use Database\Seeders\AkademikInitialSeeder;
use Database\Seeders\ProgramInitialSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SeniBudayaPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeniBudayaTpTest extends TestCase
{
    use RefreshDatabase;

    protected User $guru;
    protected TahunAjaran $ta;
    protected Semester $semGanjil;
    protected Semester $semGenap;
    protected SeniBudaya $tari;
    protected SeniBudaya $musik;
    protected SeniBudaya $padus;
    protected SeniBudaya $rupa;
    protected SeniBudaya $teater;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(SeniBudayaPermissionSeeder::class);
        $this->seed(AkademikInitialSeeder::class);
        $this->seed(ProgramInitialSeeder::class);

        $this->guru = User::factory()->create([
            'username' => 'guru_senbud_test',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->guru->assignRole('Guru');

        $this->ta = TahunAjaran::where('is_active', true)->firstOrFail();
        $this->semGanjil = Semester::where('tahun_ajaran_id', $this->ta->id)->where('semester', 'ganjil')->firstOrFail();
        $this->semGenap = Semester::where('tahun_ajaran_id', $this->ta->id)->where('semester', 'genap')->firstOrFail();

        $this->tari = SeniBudaya::create(['kode' => 'TARI', 'nama' => 'Seni Tari', 'is_active' => true]);
        $this->musik = SeniBudaya::create(['kode' => 'MUSIK', 'nama' => 'Seni Musik', 'is_active' => true]);
        $this->padus = SeniBudaya::create(['kode' => 'PADUS', 'nama' => 'Paduan Suara', 'is_active' => true]);
        $this->rupa = SeniBudaya::create(['kode' => 'RUPA', 'nama' => 'Seni Rupa', 'is_active' => true]);
        $this->teater = SeniBudaya::create(['kode' => 'TEATER', 'nama' => 'Teater', 'is_active' => true]);
    }

    public function test_tp_bank_service_syncs_20_branch_specific_tps_cleans_dummy_and_is_idempotent(): void
    {
        // Buat 1 TP dummy lama (target_asesmen = 'sts') dan 1 TP kustom guru ('TP 99')
        SeniBudayaTp::create([
            'seni_budaya_id' => $this->tari->id,
            'semester_id' => $this->semGanjil->id,
            'kode' => 'TP 1',
            'deskripsi' => 'Mengekspresikan gagasan dan karya seni budaya dengan memperhatikan estetika dan teknik dasar.',
            'target_asesmen' => 'sts',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $customTp = SeniBudayaTp::create([
            'seni_budaya_id' => $this->tari->id,
            'semester_id' => $this->semGanjil->id,
            'kode' => 'TP 99',
            'deskripsi' => 'TP kustom guru tari jaipong khusus proyek semester.',
            'target_asesmen' => 'SAS',
            'urutan' => 9,
            'is_active' => true,
        ]);

        $service = app(SeniBudayaTpBankService::class);
        $res1 = $service->syncForTahunAjaran($this->ta->id, null, true, false);

        $this->assertEquals(20, $res1['created']);
        $this->assertEquals(1, $res1['cleaned_dummy']);
        $this->assertEquals(0, SeniBudayaTp::where('target_asesmen', 'sts')->count());

        // TP kustom tetap dipertahankan
        $this->assertDatabaseHas('seni_budaya_tps', ['id' => $customTp->id, 'kode' => 'TP 99']);

        // Pastikan tiap cabang punya tepat 2 TP Ganjil (STS 1 & SAS) dan 2 TP Genap (STS 2 & SAT) — plus TP 99 kustom pada Tari SAS
        foreach ([$this->tari, $this->musik, $this->padus, $this->rupa, $this->teater] as $cabang) {
            $expectedSas = ($cabang->id === $this->tari->id) ? 2 : 1;
            $this->assertEquals(1, SeniBudayaTp::where('seni_budaya_id', $cabang->id)->where('semester_id', $this->semGanjil->id)->forAsesmen('STS 1')->count());
            $this->assertEquals($expectedSas, SeniBudayaTp::where('seni_budaya_id', $cabang->id)->where('semester_id', $this->semGanjil->id)->forAsesmen('SAS')->count());
            $this->assertEquals(1, SeniBudayaTp::where('seni_budaya_id', $cabang->id)->where('semester_id', $this->semGenap->id)->forAsesmen('STS 2')->count());
            $this->assertEquals(1, SeniBudayaTp::where('seni_budaya_id', $cabang->id)->where('semester_id', $this->semGenap->id)->forAsesmen('SAT')->count());
        }

        // Uji idempotensi saat dijalankan ulang
        $res2 = $service->syncForTahunAjaran($this->ta->id, null, true, false);
        $this->assertEquals(0, $res2['created']);
        $this->assertEquals(0, $res2['updated']);
        $this->assertEquals(20, $res2['unchanged']);
    }

    public function test_guru_with_seni_budaya_kelola_can_manage_and_generate_standard_tps_via_livewire(): void
    {
        $this->actingAs($this->guru);

        // 1. Klik tombol Isi TP Standar (Semua Cabang) sebagai Guru
        Livewire::test(SeniBudayaTpIndex::class)
            ->set('selectedSemesterId', $this->semGanjil->id)
            ->call('generateStandardTps', true)
            ->assertHasNoErrors();

        $this->assertEquals(10, SeniBudayaTp::where('semester_id', $this->semGanjil->id)->count());
        $this->assertEquals(10, SeniBudayaTp::where('semester_id', $this->semGenap->id)->count());

        // 2. Uji tambah, edit, dan hapus TP kustom oleh Guru (menggunakan permission seni_budaya.kelola)
        Livewire::test(SeniBudayaTpIndex::class)
            ->set('selectedCabangId', $this->padus->id)
            ->set('selectedSemesterId', $this->semGanjil->id)
            ->call('openCreateModal')
            ->set('kode', 'TP 3')
            ->set('deskripsi', 'Melatih harmoni akapela kelompok kecil.')
            ->set('target_asesmen', 'SAS')
            ->set('urutan', 3)
            ->call('save')
            ->assertHasNoErrors();

        $createdTp = SeniBudayaTp::where('seni_budaya_id', $this->padus->id)
            ->where('semester_id', $this->semGanjil->id)
            ->where('kode', 'TP 3')
            ->firstOrFail();

        Livewire::test(SeniBudayaTpIndex::class)
            ->call('delete', $createdTp->id);

        $this->assertDatabaseMissing('seni_budaya_tps', ['id' => $createdTp->id]);
    }

    public function test_seni_budaya_penilaian_and_rapor_wikrama_filter_tps_by_assessment_period(): void
    {
        app(SeniBudayaTpBankService::class)->syncForTahunAjaran($this->ta->id, null, true, false);

        $rombel = Rombel::where('tahun_ajaran_id', $this->ta->id)->firstOrFail();
        $rayon = Rayon::create(['nama' => 'Rayon Test', 'wilayah_cakupan' => 'Garut']);
        $siswa = Siswa::create([
            'nama' => 'Siti Padus',
            'nipd' => '2026999',
            'nisn' => '0099999999',
            'rombel_id' => $rombel->id,
            'rayon_id' => $rayon->id,
            'tahun_ajaran_id' => $this->ta->id,
            'is_active' => true,
        ]);

        SeniBudayaAnggota::create([
            'seni_budaya_id' => $this->padus->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $this->semGanjil->id,
            'sts_1' => 88,
            'nilai_akhir_sts_1' => 91,
            'sas' => 92,
            'nilai_akhir_sas' => 94,
            'nilai_akhir' => 94,
            'nilai_presensi' => 100,
            'status_keanggotaan' => 'aktif',
        ]);

        // Cek filter di RaporScoreService periode 9M1 (STS 1) vs 9M2 (SAS)
        $raporService = app(RaporScoreService::class);

        $records9M1 = $raporService->getWikramaAcademicRecords($siswa, $this->semGanjil, '9M1');
        $seni9M1 = $records9M1->firstWhere('is_seni', true);
        $this->assertNotNull($seni9M1);
        $this->assertCount(1, $seni9M1->tps);
        $this->assertEquals('TP 1', $seni9M1->tps[0]->kode);
        $this->assertStringContainsString('diafragma', $seni9M1->tps[0]->deskripsi);

        $records9M2 = $raporService->getWikramaAcademicRecords($siswa, $this->semGanjil, '9M2');
        $seni9M2 = $records9M2->firstWhere('is_seni', true);
        $this->assertNotNull($seni9M2);
        $this->assertCount(1, $seni9M2->tps);
        $this->assertEquals('TP 2', $seni9M2->tps[0]->kode);
        $this->assertStringContainsString('repertoar', $seni9M2->tps[0]->deskripsi);

        // Cek filter TP di komponen Livewire SeniBudayaPenilaian saat ganti periode STS 1 vs SAS
        $this->actingAs($this->guru);
        Livewire::test(SeniBudayaPenilaian::class, ['seni_budaya_id' => $this->padus->id])
            ->set('activePeriod', 'STS 1')
            ->call('openTpModal', $siswa->id)
            ->assertSee('TP 1')
            ->assertDontSee('TP 2')
            ->set('activePeriod', 'SAS')
            ->call('openTpModal', $siswa->id)
            ->assertSee('TP 2')
            ->assertDontSee('TP 1')
            ->set('showTpModal', false)
            ->call('generateDeskripsiSemua')
            ->call('saveAll');

        $anggota = SeniBudayaAnggota::where('siswa_id', $siswa->id)->firstOrFail();
        $this->assertStringContainsString('repertoar', (string) $anggota->deskripsi_tertinggi);
    }

    public function test_generate_deskripsi_formats_indonesian_list_grammar_cleanly(): void
    {
        $tp1 = SeniBudayaTp::create([
            'seni_budaya_id' => $this->rupa->id,
            'semester_id' => $this->semGanjil->id,
            'kode' => 'TP 1',
            'deskripsi' => 'Mengeksplorasi garis dan bentuk dasar.',
            'target_asesmen' => 'STS 1',
            'urutan' => 1,
            'is_active' => true,
        ]);
        $tp2 = SeniBudayaTp::create([
            'seni_budaya_id' => $this->rupa->id,
            'semester_id' => $this->semGanjil->id,
            'kode' => 'TP 2',
            'deskripsi' => 'Mengaplikasikan motif batik Garut.',
            'target_asesmen' => 'SAS',
            'urutan' => 2,
            'is_active' => true,
        ]);
        $tp3 = SeniBudayaTp::create([
            'seni_budaya_id' => $this->rupa->id,
            'semester_id' => $this->semGanjil->id,
            'kode' => 'TP 3',
            'deskripsi' => 'Memamerkan portofolio karya seni.',
            'target_asesmen' => 'SAS',
            'urutan' => 3,
            'is_active' => true,
        ]);

        $service = app(SeniBudayaService::class);

        $two = $service->generateDeskripsi([$tp1->id, $tp2->id], [], $this->rupa->id);
        $this->assertEquals(
            'Menunjukkan penguasaan yang sangat baik dalam mengeksplorasi garis dan bentuk dasar dan mengaplikasikan motif batik Garut.',
            $two['deskripsi_tertinggi']
        );

        $three = $service->generateDeskripsi([$tp1->id, $tp2->id, $tp3->id], [], $this->rupa->id);
        $this->assertEquals(
            'Menunjukkan penguasaan yang sangat baik dalam mengeksplorasi garis dan bentuk dasar, mengaplikasikan motif batik Garut, dan memamerkan portofolio karya seni.',
            $three['deskripsi_tertinggi']
        );
    }
}
