<?php

namespace Tests\Feature\Rapor;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Rapor\Livewire\RaporPemerintahIndex;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
