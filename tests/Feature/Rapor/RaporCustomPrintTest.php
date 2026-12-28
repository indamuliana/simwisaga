<?php

namespace Tests\Feature\Rapor;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\MapelPilihanAnggota;
use App\Modules\Akademik\Models\PenugasanMengajar;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Kesiswaan\Models\SiswaOrangTua;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Rapor\Livewire\RaporPemerintahIndex;
use App\Modules\Rapor\Services\RaporScoreService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RaporCustomPrintTest extends TestCase
{
    use RefreshDatabase;

    private function seedCustomPrintFixture(): array
    {
        $ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $ta->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $pplg = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG', 'is_active' => true]);
        $htl = Jurusan::create(['kode' => 'HTL', 'nama' => 'Perhotelan', 'is_active' => true]);

        $rombelXi = Rombel::create(['tahun_ajaran_id' => $ta->id, 'jurusan_id' => $pplg->id, 'nama' => 'XI PPLG 1', 'tingkat' => 'XI']);
        $rombelXiiPplg = Rombel::create(['tahun_ajaran_id' => $ta->id, 'jurusan_id' => $pplg->id, 'nama' => 'XII PPLG 1', 'tingkat' => 'XII']);
        $rombelXiiHtl = Rombel::create(['tahun_ajaran_id' => $ta->id, 'jurusan_id' => $htl->id, 'nama' => 'XII HTL 1', 'tingkat' => 'XII']);

        $rayonA = Rayon::create(['nama' => 'Alik 1']);
        $rayonZ = Rayon::create(['nama' => 'Zebra 9']);

        $sXi = Siswa::create(['nama' => 'Andi XI', 'nipd' => '125001', 'nisn' => '009001', 'rombel_id' => $rombelXi->id, 'rayon_id' => $rayonA->id, 'is_active' => true, 'status' => 'aktif']);
        $sXiiPplgZ = Siswa::create(['nama' => 'Budi XII PPLG', 'nipd' => '124001', 'nisn' => '008001', 'rombel_id' => $rombelXiiPplg->id, 'rayon_id' => $rayonZ->id, 'is_active' => true, 'status' => 'aktif']);
        $sXiiHtlA = Siswa::create(['nama' => 'Citra XII HTL', 'nipd' => '124002', 'nisn' => '008002', 'rombel_id' => $rombelXiiHtl->id, 'rayon_id' => $rayonA->id, 'is_active' => true, 'status' => 'aktif']);

        $role = Role::firstOrCreate(['name' => 'Admin']);
        foreach (['rapor.lihat', 'rapor.cetak', 'pkl.cetak'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName]);
            $role->givePermissionTo($perm);
        }
        $admin = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $admin->assignRole($role);

        return compact('ta', 'semester', 'rombelXi', 'rombelXiiPplg', 'rombelXiiHtl', 'rayonA', 'rayonZ', 'sXi', 'sXiiPplgZ', 'sXiiHtlA', 'admin');
    }

    public function test_cetak_custom_modal_supports_multi_rombel_rayon_filter_and_sort(): void
    {
        $f = $this->seedCustomPrintFixture();

        $this->actingAs($f['admin'])
            ->get('/rapor/pemerintah')
            ->assertOk()
            ->assertSee('Cetak Custom');

        Livewire::actingAs($f['admin'])
            ->test(RaporPemerintahIndex::class)
            ->call('openCustomPrintModal')
            ->assertSet('showCustomPrintModal', true)
            ->call('selectCustomRombelPreset', 'XII')
            ->assertSet('customPrintSiswasCount', 2)
            ->set('customSortBy', 'rayon')
            ->set('customRayonIds', [(string) $f['rayonA']->id])
            ->assertSet('customPrintSiswasCount', 1)
            ->call('selectCustomRayonPreset', 'none')
            ->call('selectCustomRombelPreset', 'all')
            ->assertSet('customPrintSiswasCount', 3)
            ->set('customPrintDoc', 'pkl')
            ->assertSet('customPrintSiswasCount', 2)
            ->set('customPrintDoc', 'gabungan')
            ->assertSet('customPrintSiswasCount', 3)
            ->assertSet('customPrintUrl', function ($url) {
                return str_contains($url, 'include_pkl=1') && str_contains($url, 'pemerintah-nilai');
            })
            ->call('selectCustomRombelPreset', 'none')
            ->assertSet('customPrintSiswasCount', 0);
    }

    public function test_combined_nilai_plus_pkl_renders_per_student_single_and_bulk(): void
    {
        $f = $this->seedCustomPrintFixture();

        // Single student combined Nilai + PKL
        $single = $this->actingAs($f['admin'])->get(route('rapor.cetak.pemerintah', [
            'siswa_id' => $f['sXiiPplgZ']->id,
            'semester_id' => $f['semester']->id,
            'include_pkl' => 1,
        ]));
        $single->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $single->headers->get('content-type'));

        // Mixed bulk combined Nilai + PKL (XI + XII PPLG + XII HTL): only XII gets PKL sheet
        $bulk = $this->actingAs($f['admin'])->get(route('rapor.cetak-massal.pemerintah', [
            'rombel_ids' => [$f['rombelXi']->id, $f['rombelXiiPplg']->id, $f['rombelXiiHtl']->id],
            'sort_by' => 'rayon',
            'semester_id' => $f['semester']->id,
            'include_pkl' => 1,
        ]));
        $bulk->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $bulk->headers->get('content-type'));

        // HTML view ordering check: Citra Nilai -> Citra PKL -> Andi XI Nilai (no PKL) -> Budi Nilai -> Budi PKL
        $rendered = view('rapor::pdf.pemerintah-nilai', [
            'includePkl' => true,
            'studentsData' => [
                [
                    'siswa' => $f['sXiiHtlA'],
                    'semester' => $f['semester'],
                    'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                    'tanggal' => '2026-12-23',
                    'groupedAcademic' => collect(),
                    'catatan' => '',
                    'rekapAbsen' => ['sakit' => 0, 'izin' => 0, 'alpha' => 0, 'alpa' => 0],
                    'ekskuls' => collect(),
                    'prestasis' => collect(),
                    'pklPlacements' => collect(),
                ],
                [
                    'siswa' => $f['sXi'],
                    'semester' => $f['semester'],
                    'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                    'tanggal' => '2026-12-23',
                    'groupedAcademic' => collect(),
                    'catatan' => '',
                    'rekapAbsen' => ['sakit' => 0, 'izin' => 0, 'alpha' => 0, 'alpa' => 0],
                    'ekskuls' => collect(),
                    'prestasis' => collect(),
                    'pklPlacements' => collect(),
                ],
            ],
        ])->render();

        $posCitraNilai = strpos($rendered, '>A. Nilai Akademik<');
        $posCitraPkl = strpos($rendered, 'DAFTAR NILAI PESERTA DIDIK');
        $posAndiNilai = strpos($rendered, '>A. Nilai Akademik<', $posCitraNilai + 1);
        $pklCount = substr_count($rendered, 'DAFTAR NILAI PESERTA DIDIK');
        $this->assertNotFalse($posCitraNilai);
        $this->assertNotFalse($posCitraPkl);
        $this->assertNotFalse($posAndiNilai);
        $this->assertGreaterThan($posCitraNilai, $posCitraPkl);
        $this->assertGreaterThan($posCitraPkl, $posAndiNilai);
        $this->assertSame(1, $pklCount);
    }

    public function test_bulk_custom_routes_respect_multi_filter_sorting_and_auth(): void
    {
        $f = $this->seedCustomPrintFixture();

        // Unauthorized user gets 403
        $plain = User::factory()->create(['is_active' => true]);
        $this->actingAs($plain)->get(route('rapor.cetak-massal.pemerintah', [
            'rombel_ids' => [$f['rombelXiiPplg']->id, $f['rombelXiiHtl']->id],
            'sort_by' => 'rayon',
            'semester_id' => $f['semester']->id,
        ]))->assertForbidden();

        // Real multi-rombel + sort_by=rayon PDF response
        $resp = $this->actingAs($f['admin'])->get(route('rapor.cetak-massal.pemerintah', [
            'rombel_ids' => [$f['rombelXiiPplg']->id, $f['rombelXiiHtl']->id],
            'sort_by' => 'rayon',
            'semester_id' => $f['semester']->id,
        ]));
        $resp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('content-type'));

        // Multi-rombel PKL bulk route skips XI and succeeds for XII
        $pklResp = $this->actingAs($f['admin'])->get(route('rapor.cetak-massal.pkl', [
            'rombel_ids' => [$f['rombelXi']->id, $f['rombelXiiPplg']->id, $f['rombelXiiHtl']->id],
            'sort_by' => 'rayon',
            'semester_id' => $f['semester']->id,
        ]));
        $pklResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pklResp->headers->get('content-type'));

        // Verify sort_by=rayon puts Citra (Alik 1) before Budi (Zebra 9)
        $capturedOrder = [];
        Pdf::shouldReceive('loadView')
            ->once()
            ->with('rapor::pdf.pemerintah-nilai', \Mockery::on(function ($data) use (&$capturedOrder) {
                $capturedOrder = array_map(fn ($row) => $row['siswa']->nama, $data['studentsData']);
                return true;
            }))
            ->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('setOption')->once()->andReturnSelf();
        Pdf::shouldReceive('stream')->once()->andReturn(response('pdf', 200));

        $this->actingAs($f['admin'])->get(route('rapor.cetak-massal.pemerintah', [
            'rombel_ids' => [$f['rombelXiiPplg']->id, $f['rombelXiiHtl']->id],
            'sort_by' => 'rayon',
            'semester_id' => $f['semester']->id,
        ]))->assertOk();

        $this->assertSame(['Citra XII HTL', 'Budi XII PPLG'], $capturedOrder);
    }

    public function test_identitas_pdf_renders_parent_and_birth_order_fields(): void
    {
        $f = $this->seedCustomPrintFixture();
        $siswa = $f['sXi'];
        $siswa->update([
            'anak_ke_berapa' => 3,
            'kelurahan' => 'Tegal Gundil',
            'kecamatan' => 'Bogor Utara',
            'alamat' => 'Jl. Raya Pajajaran',
            'rt' => '01',
            'rw' => '02',
        ]);
        SiswaOrangTua::create([
            'siswa_id' => $siswa->id,
            'hubungan' => 'ayah',
            'nama' => 'Muhyono',
            'pekerjaan' => 'Karyawan Swasta',
        ]);
        SiswaOrangTua::create([
            'siswa_id' => $siswa->id,
            'hubungan' => 'ibu',
            'nama' => 'Umiyati',
            'pekerjaan' => 'Ibu Rumah Tangga',
        ]);

        $html = view('rapor::pdf.identitas', ['siswa' => $siswa->fresh('orangTuas')])->render();
        $this->assertStringContainsString('Tegal Gundil', $html);
        $this->assertStringContainsString('Muhyono', $html);
        $this->assertStringContainsString('Karyawan Swasta', $html);
        $this->assertStringContainsString('Umiyati', $html);
        $this->assertStringContainsString('Ibu Rumah Tangga', $html);
        $this->assertStringContainsString('>3<', $html);

        $this->actingAs($f['admin'])
            ->get(route('rapor.cetak.identitas', ['siswa_id' => $siswa->id]))
            ->assertOk();
    }

    public function test_pembimbing_rayon_and_subject_teacher_scoping_and_access(): void
    {
        $f = $this->seedCustomPrintFixture();

        $lihatOnly = Role::firstOrCreate(['name' => 'Guru Terbatas']);
        $lihatOnly->syncPermissions([Permission::firstOrCreate(['name' => 'rapor.lihat'])]);

        // 1. Pembimbing rayon linked via users.id (with a different pegawais.id)
        $pembimbingUser = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $pembimbingUser->assignRole($lihatOnly);
        Pegawai::create([
            'user_id' => $pembimbingUser->id,
            'nama_lengkap' => 'Pembimbing Rayon Test',
            'nik' => '1111222233334444',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'gty',
            'is_active' => true,
        ]);
        $f['rayonA']->update(['pembimbing_id' => $pembimbingUser->id]);

        $this->assertTrue($pembimbingUser->fresh()->canViewStudent($f['sXi']));
        $this->assertFalse($pembimbingUser->fresh()->canViewStudent($f['sXiiPplgZ']));

        Livewire::actingAs($pembimbingUser->fresh())
            ->test(RaporPemerintahIndex::class)
            ->set('filterScope', 'rayon')
            ->set('selectedRayonId', $f['rayonA']->id)
            ->assertSet('canBulkPrintCurrentScope', true)
            ->assertSet('availableRayons', fn ($list) => $list->pluck('id')->all() === [$f['rayonA']->id]);

        // 2. Subject teacher (not wali kelas, not pembimbing rayon): sees only taught rombel, no bulk print
        $guruUser = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $guruUser->assignRole($lihatOnly);
        $guruPegawai = Pegawai::create([
            'user_id' => $guruUser->id,
            'nama_lengkap' => 'Guru Mapel Test',
            'nik' => '5555666677778888',
            'jenis_kelamin' => 'P',
            'status_kepegawaian' => 'gty',
            'is_active' => true,
        ]);
        $mapel = Mapel::create(['kelompok' => 'A', 'kode' => 'MTK-T', 'nama' => 'Matematika Test', 'is_active' => true]);
        PenugasanMengajar::create([
            'semester_id' => $f['semester']->id,
            'rombel_id' => $f['rombelXi']->id,
            'mapel_id' => $mapel->id,
            'pegawai_id' => $guruPegawai->id,
            'jp' => 2,
        ]);

        Livewire::actingAs($guruUser->fresh())
            ->test(RaporPemerintahIndex::class)
            ->assertSet('availableRombels', fn ($list) => $list->pluck('id')->all() === [$f['rombelXi']->id])
            ->assertSet('availableRayons', fn ($list) => $list->isEmpty())
            ->assertSet('canBulkPrintCurrentScope', false)
            ->assertDontSee('Cetak Massal Nilai')
            ->assertDontSee('wire:click="openCustomPrintModal"', false);

        $this->actingAs($guruUser->fresh())
            ->get(route('rapor.cetak.pemerintah', ['siswa_id' => $f['sXi']->id, 'semester_id' => $f['semester']->id]))
            ->assertOk();
        $this->actingAs($guruUser->fresh())
            ->get(route('rapor.cetak.pemerintah', ['siswa_id' => $f['sXiiPplgZ']->id, 'semester_id' => $f['semester']->id]))
            ->assertForbidden();
    }

    public function test_single_non_xii_rombel_pkl_bulk_route_rejects_and_max_bulk_cap_enforced(): void
    {
        $f = $this->seedCustomPrintFixture();

        // Single non-XII rombel should redirect with error rather than printing blank PKL sheets
        $this->actingAs($f['admin'])
            ->from('/rapor/pemerintah')
            ->get(route('rapor.cetak-massal.pkl', [
                'rombel_ids' => [$f['rombelXi']->id],
                'sort_by' => 'rombel',
                'semester_id' => $f['semester']->id,
            ]))
            ->assertRedirect('/rapor/pemerintah')
            ->assertSessionHas('error');

        // Seed 100 more students in rombelXi so total in rombelXi = 101 > MAX_BULK_STUDENTS (100)
        $bulkRows = [];
        for ($i = 1; $i <= 100; $i++) {
            $bulkRows[] = [
                'nama' => 'Siswa Cap ' . $i,
                'nipd' => '990' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'nisn' => '00990' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'rombel_id' => $f['rombelXi']->id,
                'rayon_id' => $f['rayonA']->id,
                'is_active' => true,
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('siswas')->insert($bulkRows);

        $this->actingAs($f['admin'])
            ->from('/rapor/pemerintah')
            ->get(route('rapor.cetak-massal.pemerintah', [
                'rombel_ids' => [$f['rombelXi']->id],
                'semester_id' => $f['semester']->id,
            ]))
            ->assertRedirect('/rapor/pemerintah')
            ->assertSessionHas('error');

        Livewire::actingAs($f['admin'])
            ->test(RaporPemerintahIndex::class)
            ->call('openCustomPrintModal')
            ->set('customRombelIds', [(string) $f['rombelXi']->id])
            ->assertSet('customPrintSiswasCount', 101)
            ->assertSee('Maksimal 100 siswa per sekali cetak PDF');
    }

    public function test_bulk_pemerintah_eliminates_mapil_and_pengaturan_n_plus_one(): void
    {
        $f = $this->seedCustomPrintFixture();
        PengaturanPenilaian::create([
            'bobot_tp' => 40,
            'bobot_sts' => 30,
            'bobot_nh' => 30,
            'nh_default_value' => 100,
        ]);

        $mapil = MapelPilihan::create([
            'tahun_ajaran_id' => $f['ta']->id,
            'kode' => 'MP-TEST',
            'nama' => 'Mapel Pilihan Test',
            'tingkats' => ['XI'],
            'kkm_default' => 75,
            'jp' => 2,
            'is_active' => true,
        ]);

        $siswas = collect([$f['sXi']]);
        for ($i = 1; $i <= 4; $i++) {
            $siswas->push(Siswa::create([
                'nama' => 'Mapil Siswa ' . $i,
                'nipd' => '12510' . $i,
                'nisn' => '00910' . $i,
                'rombel_id' => $f['rombelXi']->id,
                'rayon_id' => $f['rayonA']->id,
                'is_active' => true,
                'status' => 'aktif',
            ]));
        }
        foreach ($siswas as $s) {
            MapelPilihanAnggota::create([
                'mapel_pilihan_id' => $mapil->id,
                'siswa_id' => $s->id,
                'tahun_ajaran_id' => $f['ta']->id,
                'status' => 'aktif',
            ]);
        }

        $service = app(RaporScoreService::class);
        $service->clearCache();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->preloadCohort($siswas, $f['semester']);
        foreach ($siswas as $s) {
            $service->getPemerintahAcademicRecords($s, $f['semester']);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $byTable = [];
        foreach ($queries as $q) {
            if (preg_match('/from `([^`]+)`/i', $q['query'], $m)) {
                $byTable[$m[1]] = ($byTable[$m[1]] ?? 0) + 1;
            }
        }

        $this->assertLessThanOrEqual(1, $byTable['pengaturan_penilaians'] ?? 0);
        $this->assertLessThanOrEqual(1, $byTable['mapel_pilihan_anggotas'] ?? 0);
    }
}
