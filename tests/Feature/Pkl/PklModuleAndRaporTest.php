<?php

namespace Tests\Feature\Pkl;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Pkl\Livewire\PklPenempatanIndex;
use App\Modules\Pkl\Models\NilaiPklSidang;
use App\Modules\Pkl\Models\NilaiPklTp;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Services\PklExcelService;
use App\Modules\Pkl\Services\PklScoreService;
use App\Modules\Rapor\Services\CatatanWaliKelasGeneratorService;
use App\Modules\Rapor\Services\RaporScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PklModuleAndRaporTest extends TestCase
{
    use RefreshDatabase;

    private function seedAcademicFixture(): array
    {
        $ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $ta->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $pplg = Jurusan::create(['kode' => 'PPLG', 'nama' => 'Pengembangan Perangkat Lunak dan Gim', 'is_active' => true]);
        $tjkt = Jurusan::create(['kode' => 'TJKT', 'nama' => 'Teknik Jaringan Komputer dan Telekomunikasi', 'is_active' => true]);

        $rombelXiiPplg = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $pplg->id,
            'nama' => 'XII PPLG 1',
            'tingkat' => 'XII',
        ]);
        $rombelXiiTjkt = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $tjkt->id,
            'nama' => 'XII TJKT 1',
            'tingkat' => 'XII',
        ]);
        $rombelXiPplg = Rombel::create([
            'tahun_ajaran_id' => $ta->id,
            'jurusan_id' => $pplg->id,
            'nama' => 'XI PPLG 1',
            'tingkat' => 'XI',
        ]);

        $siswaXiiA = Siswa::create([
            'nama' => 'Budi Santoso',
            'nipd' => '24251001',
            'nisn' => '0071234567',
            'rombel_id' => $rombelXiiPplg->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        $siswaXiiB = Siswa::create([
            'nama' => 'Ani Wijaya',
            'nipd' => '24251002',
            'nisn' => '0071234568',
            'rombel_id' => $rombelXiiTjkt->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        $siswaXi = Siswa::create([
            'nama' => 'Cici Kartika',
            'nipd' => '25261001',
            'nisn' => '0081234567',
            'rombel_id' => $rombelXiPplg->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);

        KelompokMapel::firstOrCreate(['kode' => 'A'], ['nama' => 'Muatan Umum', 'urutan' => 1]);
        KelompokMapel::firstOrCreate(['kode' => 'B'], ['nama' => 'Muatan Kejuruan', 'urutan' => 2]);

        return compact('ta', 'semester', 'pplg', 'tjkt', 'rombelXiiPplg', 'rombelXiiTjkt', 'rombelXiPplg', 'siswaXiiA', 'siswaXiiB', 'siswaXi');
    }

    private function makeAdminUser(): User
    {
        foreach (['pkl.lihat', 'pkl.kelola', 'pkl.nilai', 'pkl.cetak', 'rapor.lihat', 'rapor.cetak'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $role = Role::findOrCreate('Admin', 'web');
        $role->givePermissionTo(['pkl.lihat', 'pkl.kelola', 'pkl.nilai', 'pkl.cetak', 'rapor.lihat', 'rapor.cetak']);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        return $user;
    }

    public function test_tp_seeding_idempotent_multi_jurusan_dudi_and_weighted_score_calculation(): void
    {
        $f = $this->seedAcademicFixture();
        $service = app(PklScoreService::class);

        $firstSeed = $service->seedDefaultTps($f['semester']);
        $this->assertSame(8, $firstSeed); // 4 TP x 2 jurusan
        $this->assertSame(0, $service->seedDefaultTps($f['semester'])); // idempoten

        $periode = PklPeriode::create([
            'semester_id' => $f['semester']->id,
            'nama' => 'PKL Sem 1 2026/2027',
            'tanggal_mulai_default' => '2026-07-01',
            'tanggal_selesai_default' => '2026-11-30',
            'bobot_dudi' => 60,
            'bobot_sidang' => 40,
            'kkm' => 75,
            'is_active' => true,
        ]);

        // 1 DUDI menampung 2 jurusan dengan rentang tanggal berangkat-pulang berbeda
        $dudi = PklDudi::create([
            'nama' => 'PT Teknologi Digital Nusantara',
            'kota' => 'Bandung',
            'is_active' => true,
        ]);

        $pA = PklPenempatan::create([
            'pkl_periode_id' => $periode->id,
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiA']->id,
            'pkl_dudi_id' => $dudi->id,
            'instruktur_nama' => 'Andi Wijaya, S.Kom.',
            'pembimbing_nama_manual' => 'Siti Aminah, S.Pd.',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-11-30',
            'sakit' => 1,
            'catatan_instruktur' => 'Inisiatif sangat baik dalam tim.',
        ]);

        $pB = PklPenempatan::create([
            'pkl_periode_id' => $periode->id,
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiB']->id,
            'pkl_dudi_id' => $dudi->id,
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-12-15',
        ]);

        $this->assertNotSame($pA->tanggal_mulai->format('Y-m-d'), $pB->tanggal_mulai->format('Y-m-d'));
        $this->assertSame(2, $dudi->penempatans()->count());

        // Nilai DUDI 4 TP untuk Budi: 92, 90, 91, 70 -> rata = 85.75
        $tpsPplg = PklTp::where('semester_id', $f['semester']->id)->where('jurusan_id', $f['pplg']->id)->orderBy('urutan')->get();
        foreach ([92, 90, 91, 70] as $i => $skor) {
            NilaiPklTp::create([
                'pkl_penempatan_id' => $pA->id,
                'pkl_tp_id' => $tpsPplg[$i]->id,
                'skor' => $skor,
            ]);
        }

        // Nilai Sidang (13 aspek skala 0-100): Laporan 90, Presentasi 85, Sikap 80, TJ 75 -> rata = 82.5
        $sidangScores = [
            'lap_sistematika' => 90, 'lap_isi' => 90, 'lap_bahasa' => 90, 'lap_kerapian' => 90,
            'pres_media' => 85, 'pres_penguasaan' => 85, 'pres_waktu' => 85,
            'sikap_etika' => 80, 'sikap_penampilan' => 80, 'sikap_tanggung_jawab' => 80,
            'tj_ketepatan' => 75, 'tj_sikap' => 75, 'tj_argumentasi' => 75,
        ];
        $calcSidang = $service->calculateSidang($sidangScores);
        $this->assertEquals(90.0, $calcSidang['nilai_laporan']);
        $this->assertEquals(85.0, $calcSidang['nilai_presentasi']);
        $this->assertEquals(80.0, $calcSidang['nilai_sikap']);
        $this->assertEquals(75.0, $calcSidang['nilai_tanya_jawab']);
        $this->assertEquals(82.5, $calcSidang['nilai_sidang']);

        // Cek parsial Sidang (seperti Djamoo / Basiran yang ada aspek kosong -> nilai_sidang tetap null)
        $partialSidang = $service->calculateSidang(array_merge($sidangScores, ['tj_ketepatan' => null]));
        $this->assertEquals(75.0, $partialSidang['nilai_tanya_jawab']);
        $this->assertNull($partialSidang['nilai_sidang']);

        NilaiPklSidang::create(array_merge(['pkl_penempatan_id' => $pA->id], $sidangScores));

        $na = $service->recalculatePenempatan($pA);
        // NA = 85.75 * 0.60 + 82.50 * 0.40 = 51.45 + 33.00 = 84.45
        $this->assertEquals(85.75, (float) $na->nilai_dudi);
        $this->assertEquals(82.5, (float) $na->nilai_sidang);
        $this->assertEquals(84.45, (float) $na->nilai_akhir);
        $this->assertSame('kompeten', $na->status);
        $this->assertStringContainsString('Menunjukkan penguasaan', (string) $na->deskripsi_tertinggi);
        $this->assertStringContainsString('Perlu bimbingan', (string) $na->deskripsi_terendah);

        // Integrasi Rapor Pemerintah XII vs XI
        $raporService = app(RaporScoreService::class);
        $xiiRows = $raporService->getPemerintahAcademicRecords($f['siswaXiiA'], $f['semester']);
        $pklRow = $xiiRows->firstWhere('mapel_nama', 'Praktik Kerja Lapangan');
        $this->assertNotNull($pklRow);
        $this->assertSame('B', $pklRow->kelompok_kode);
        $this->assertEquals(84.45, (float) $pklRow->nilai_akhir);

        $xiRows = $raporService->getPemerintahAcademicRecords($f['siswaXi'], $f['semester']);
        $this->assertNull($xiRows->firstWhere('mapel_nama', 'Praktik Kerja Lapangan'));

        // Alias Catatan Wali Kelas
        $this->assertSame('PKL', app(CatatanWaliKelasGeneratorService::class)->shortMapelName('Praktik Kerja Lapangan'));
    }

    public function test_excel_template_preview_and_commit_import(): void
    {
        $f = $this->seedAcademicFixture();
        $excelService = app(PklExcelService::class);

        $spreadsheet = $excelService->buildTemplateSpreadsheet($f['semester'], $f['rombelXiiPplg']->id);
        $sheet = $spreadsheet->getSheet(0);
        // Isi baris 2 (Budi Santoso)
        $sheet->setCellValue('F2', 'PT Nusantara Jaya');
        $sheet->setCellValue('G2', 'Garut');
        $sheet->setCellValue('I2', '2026-07-10');
        $sheet->setCellValue('J2', '2026-11-20');
        $sheet->setCellValue('K2', 'Pak Hendra');
        $sheet->setCellValue('M2', 90);
        $sheet->setCellValue('N2', 88);
        $sheet->setCellValue('O2', 86);
        $sheet->setCellValue('P2', 84);
        // Isi 13 kolom Sidang skala 0-100 (kolom U..AG = index 21..33) dengan nilai 87.5
        for ($c = 21; $c <= 33; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$colLetter}2", 87.5);
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'pkl_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpFile);

        $preview = $excelService->previewImport($tmpFile, $f['semester']);
        @unlink($tmpFile);

        $this->assertSame(1, $preview['valid_count']);
        $this->assertSame(0, $preview['error_count']);

        $res = $excelService->commitImport($preview['rows'], $f['semester']);
        $this->assertSame(1, $res['imported']);

        $p = PklPenempatan::with('nilaiAkhir')->where('siswa_id', $f['siswaXiiA']->id)->first();
        $this->assertNotNull($p);
        $this->assertSame('PT Nusantara Jaya', $p->dudi->nama);
        $this->assertEquals(87.0, (float) $p->nilaiAkhir->nilai_dudi);
        $this->assertEquals(87.5, (float) $p->nilaiAkhir->nilai_sidang);
        $this->assertEquals(87.2, (float) $p->nilaiAkhir->nilai_akhir);
    }

    public function test_pemerintah_and_pkl_views_and_routes_with_auth(): void
    {
        $f = $this->seedAcademicFixture();
        $admin = $this->makeAdminUser();

        // Render Blade PDF view untuk XII (tanpa Ekstrakurikuler) dan XI (dengan Ekstrakurikuler)
        $htmlXii = view('rapor::pdf.pemerintah-nilai', [
            'studentsData' => [[
                'siswa' => $f['siswaXiiA'],
                'semester' => $f['semester'],
                'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                'tanggal' => '2026-12-23',
                'groupedAcademic' => collect(),
                'catatan' => 'Baik sekali.',
                'rekapAbsen' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                'ekskuls' => collect(),
                'prestasis' => collect(),
                'pklPlacements' => collect(),
            ]],
        ])->render();
        $this->assertStringNotContainsString('Ekstrakurikuler', $htmlXii);
        $this->assertStringContainsString('B. Ketidakhadiran', $htmlXii);

        $htmlXi = view('rapor::pdf.pemerintah-nilai', [
            'studentsData' => [[
                'siswa' => $f['siswaXi'],
                'semester' => $f['semester'],
                'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                'tanggal' => '2026-12-23',
                'groupedAcademic' => collect(),
                'catatan' => 'Baik.',
                'rekapAbsen' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                'ekskuls' => collect(),
                'prestasis' => collect(),
                'pklPlacements' => collect(),
            ]],
        ])->render();
        $this->assertStringContainsString('B. Ekstrakurikuler', $htmlXi);

        // Unauthorized user ditolak 403
        $plainUser = User::factory()->create(['is_active' => true]);
        $this->actingAs($plainUser)->get('/pkl/master')->assertForbidden();
        $this->actingAs($plainUser)->get(route('rapor.cetak-massal.pkl', [
            'scope' => 'rombel',
            'target_id' => $f['rombelXiiPplg']->id,
            'semester_id' => $f['semester']->id,
        ]))->assertForbidden();

        // Admin akses seluruh halaman PKL & cetak PDF PKL satuan/massal
        $this->actingAs($admin)->get('/pkl/master')->assertOk();
        $this->actingAs($admin)->get('/pkl/penempatan')->assertOk();
        $this->actingAs($admin)->get('/pkl/penilaian')->assertOk();

        $pdfSingle = $this->actingAs($admin)->get(route('rapor.cetak.pkl', [
            'siswa_id' => $f['siswaXiiA']->id,
            'semester_id' => $f['semester']->id,
        ]));
        $pdfSingle->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfSingle->headers->get('content-type'));

        $pdfBulk = $this->actingAs($admin)->get(route('rapor.cetak-massal.pkl', [
            'scope' => 'rombel',
            'target_id' => $f['rombelXiiPplg']->id,
            'semester_id' => $f['semester']->id,
        ]));
        $pdfBulk->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfBulk->headers->get('content-type'));

        // Pastikan tanda tangan Guru Pembimbing di pkl-nilai memakai Pembimbing Rayon siswa
        $rayon = \App\Modules\Akademik\Models\Rayon::create([
            'nama' => 'Alik 5',
            'pembimbing_nama_manual' => 'Eva Adilah, S.Pd',
        ]);
        $f['siswaXiiA']->update(['rayon_id' => $rayon->id]);
        $htmlPkl = view('rapor::pdf.pkl-nilai', [
            'studentsData' => [[
                'siswa' => $f['siswaXiiA']->fresh(['rombel.jurusan', 'rayon.pembimbing.pegawai']),
                'semester' => $f['semester'],
                'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                'tanggal' => '2026-12-23',
                'pklPlacements' => collect(),
            ]],
        ])->render();
        $this->assertStringContainsString('Eva Adilah, S.Pd', $htmlPkl);
    }

    public function test_penempatan_pkl_durasi_bulan_dan_instruktur_bersih_pada_rapor_pkl(): void
    {
        $f = $this->seedAcademicFixture();
        $periode = PklPeriode::create([
            'semester_id' => $f['semester']->id,
            'nama' => 'PKL Gelombang 1 2026/2027',
            'tanggal_mulai_default' => '2026-07-06',
            'tanggal_selesai_default' => '2026-12-10',
            'bobot_dudi' => 60,
            'bobot_sidang' => 40,
            'kkm' => 75,
            'is_active' => true,
        ]);
        $dudi = PklDudi::create([
            'nama' => 'CV Lima Sinergi Temu Sushi Garut',
            'alamat' => 'Jl. Bank No.17, Garut Kota',
            'kota' => 'Kab. Garut',
            'kontak_nama' => 'Amel',
            'kontak_telepon' => '+62 882-2652-8883',
            'is_active' => true,
        ]);
        $penempatan = PklPenempatan::create([
            'pkl_periode_id' => $periode->id,
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiA']->id,
            'pkl_dudi_id' => $dudi->id,
            'instruktur_nama' => 'Amel',
            'tanggal_mulai' => '2026-09-09',
            'tanggal_selesai' => '2026-11-30',
            'durasi_bulan' => 2.8,
            'status' => 'aktif',
        ]);

        $this->assertSame(2.8, $penempatan->durasi_bulan_efektif);
        $this->assertSame('2,8 bulan', $penempatan->durasi_label);

        $htmlPkl = view('rapor::pdf.pkl-nilai', [
            'studentsData' => [[
                'siswa' => $f['siswaXiiA']->fresh(['rombel.jurusan', 'rayon.pembimbing.pegawai']),
                'semester' => $f['semester'],
                'sekolah' => new \App\Modules\Sistem\Models\School(['nama' => 'SMK Wikrama 1 Garut', 'kabupaten' => 'Garut']),
                'tanggal' => '2026-12-23',
                'pklPlacements' => collect([$penempatan->load(['periode', 'dudi', 'pembimbing', 'nilaiTps.tp', 'nilaiSidang', 'nilaiAkhir'])]),
            ]],
        ])->render();

        $this->assertStringContainsString('CV Lima Sinergi Temu Sushi Garut', $htmlPkl);
        $this->assertStringContainsString('Amel', $htmlPkl);
        $this->assertStringNotContainsString('wa.me/', $htmlPkl);
    }

    public function test_penempatan_groups_students_by_industry_and_shows_unplaced_xii_cards_per_jurusan(): void
    {
        $f = $this->seedAcademicFixture();
        $admin = $this->makeAdminUser();

        $siswaUnplacedPplg = Siswa::create([
            'nama' => 'Dina Belum PKL',
            'nipd' => '24251003',
            'nisn' => '0071234569',
            'rombel_id' => $f['rombelXiiPplg']->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        // Inactive XII student should NOT appear in unplaced counts
        Siswa::create([
            'nama' => 'Eko Pindah',
            'nipd' => '24251004',
            'nisn' => '0071234570',
            'rombel_id' => $f['rombelXiiPplg']->id,
            'is_active' => false,
            'status' => 'pindah',
        ]);

        $dudiAlpha = PklDudi::create(['nama' => 'PT Alpha Tech', 'kota' => 'Bandung', 'is_active' => true]);
        $dudiZeta = PklDudi::create(['nama' => 'PT Zeta Network', 'kota' => 'Garut', 'is_active' => true]);

        PklPenempatan::create([
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiA']->id,
            'pkl_dudi_id' => $dudiZeta->id,
            'status' => 'aktif',
        ]);
        PklPenempatan::create([
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiB']->id,
            'pkl_dudi_id' => $dudiAlpha->id,
            'status' => 'aktif',
        ]);

        Livewire::actingAs($admin)
            ->test(PklPenempatanIndex::class)
            ->assertSee('PT Alpha Tech')
            ->assertSee('PT Zeta Network')
            ->assertSee('Budi Santoso')
            ->assertSee('Ani Wijaya')
            ->assertViewHas('jurusanCards', function ($cards) {
                $pplg = $cards->firstWhere(fn ($c) => $c['jurusan']->kode === 'PPLG');
                $tjkt = $cards->firstWhere(fn ($c) => $c['jurusan']->kode === 'TJKT');
                return $pplg['total_xii'] === 2
                    && $pplg['placed_count'] === 1
                    && $pplg['unplaced_count'] === 1
                    && $tjkt['total_xii'] === 1
                    && $tjkt['unplaced_count'] === 0;
            })
            ->set('search', 'Zeta')
            ->assertSee('PT Zeta Network')
            ->assertDontSee('PT Alpha Tech')
            ->set('search', '')
            ->set('selectedJurusanId', $f['tjkt']->id)
            ->assertSee('PT Alpha Tech')
            ->assertDontSee('PT Zeta Network')
            ->call('openUnplacedModal', $f['pplg']->id)
            ->assertSet('showUnplacedModal', true)
            ->assertSee($siswaUnplacedPplg->nama)
            ->assertDontSee('Eko Pindah')
            ->assertDontSee('Cici Kartika');
    }

    public function test_efficient_assignment_prefills_dudi_and_supports_inline_dudi_creation_and_multi_student_assign(): void
    {
        $f = $this->seedAcademicFixture();
        $admin = $this->makeAdminUser();

        $siswaC = Siswa::create([
            'nama' => 'Fajar Baru',
            'nipd' => '24251005',
            'nisn' => '0071234571',
            'rombel_id' => $f['rombelXiiPplg']->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        $siswaD = Siswa::create([
            'nama' => 'Gita Baru',
            'nipd' => '24251006',
            'nisn' => '0071234572',
            'rombel_id' => $f['rombelXiiPplg']->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);
        $siswaE = Siswa::create([
            'nama' => 'Hadi Dudi Baru',
            'nipd' => '24251007',
            'nisn' => '0071234573',
            'rombel_id' => $f['rombelXiiTjkt']->id,
            'is_active' => true,
            'status' => 'aktif',
        ]);

        $dudiExisting = PklDudi::create(['nama' => 'PT Prefill Karya', 'kota' => 'Bandung', 'is_active' => true]);
        PklPenempatan::create([
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiA']->id,
            'pkl_dudi_id' => $dudiExisting->id,
            'instruktur_nama' => 'Pak Hendra',
            'instruktur_jabatan' => 'Lead Engineer',
            'pembimbing_nama_manual' => 'Bu Sari',
            'tanggal_mulai' => '2026-07-10',
            'tanggal_selesai' => '2026-12-05',
            'status' => 'aktif',
        ]);

        // 1. Open from DUDI header -> auto-prefills details & assigns 2 students at once
        Livewire::actingAs($admin)
            ->test(PklPenempatanIndex::class)
            ->call('openAssignForDudi', $dudiExisting->id)
            ->assertSet('formDudiId', $dudiExisting->id)
            ->assertSet('formInstrukturNama', 'Pak Hendra')
            ->assertSet('formInstrukturJabatan', 'Lead Engineer')
            ->assertSet('formPembimbingManual', 'Bu Sari')
            ->assertSet('formTglMulai', '2026-07-10')
            ->assertSet('formTglSelesai', '2026-12-05')
            ->set('formSiswaIds', [(string) $siswaC->id, (string) $siswaD->id])
            ->call('savePenempatan')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pkl_penempatans', [
            'siswa_id' => $siswaC->id,
            'pkl_dudi_id' => $dudiExisting->id,
            'instruktur_nama' => 'Pak Hendra',
        ]);
        $this->assertDatabaseHas('pkl_penempatans', [
            'siswa_id' => $siswaD->id,
            'pkl_dudi_id' => $dudiExisting->id,
            'pembimbing_nama_manual' => 'Bu Sari',
        ]);

        // 2. Assign unplaced student with inline creation of a brand-new DUDI
        Livewire::actingAs($admin)
            ->test(PklPenempatanIndex::class)
            ->call('openUnplacedModal', $f['tjkt']->id)
            ->set('unplacedSelectedIds', [(string) $siswaE->id])
            ->call('openAssignFromUnplaced')
            ->assertSet('showAssignModal', true)
            ->assertSet('formSiswaIds', [(string) $siswaE->id])
            ->call('toggleCreateNewDudi')
            ->set('newDudiNama', 'CV Jaringan Nusantara')
            ->set('newDudiKota', 'Garut')
            ->set('newDudiAlamat', 'Jl. Merdeka No. 10')
            ->call('savePenempatan')
            ->assertHasNoErrors();

        $newDudi = PklDudi::where('nama', 'CV Jaringan Nusantara')->first();
        $this->assertNotNull($newDudi);
        $this->assertSame('Garut', $newDudi->kota);
        $this->assertDatabaseHas('pkl_penempatans', [
            'siswa_id' => $siswaE->id,
            'pkl_dudi_id' => $newDudi->id,
            'semester_id' => $f['semester']->id,
        ]);
    }

    public function test_penempatan_export_csv_outputs_utf8_bom_sorted_by_industry_and_respects_filters_and_auth(): void
    {
        $f = $this->seedAcademicFixture();
        $admin = $this->makeAdminUser();

        $plainUser = User::factory()->create(['is_active' => true]);
        $this->actingAs($plainUser)
            ->get(route('pkl.penempatan.export-csv', ['semester_id' => $f['semester']->id]))
            ->assertForbidden();

        $viewerRole = Role::findOrCreate('Viewer PKL', 'web');
        $viewerRole->syncPermissions([Permission::findOrCreate('pkl.lihat', 'web')]);
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->assignRole($viewerRole);

        $dudiB = PklDudi::create(['nama' => 'PT Beta Industri', 'kota' => 'Jakarta', 'alamat' => 'Jl. Sudirman', 'is_active' => true]);
        $dudiA = PklDudi::create(['nama' => 'CV Alpha Studio', 'kota' => 'Bandung', 'alamat' => 'Jl. Dago', 'is_active' => true]);

        PklPenempatan::create([
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiA']->id,
            'pkl_dudi_id' => $dudiB->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-11-30',
            'instruktur_nama' => 'Mentor Beta',
            'status' => 'aktif',
        ]);
        PklPenempatan::create([
            'semester_id' => $f['semester']->id,
            'siswa_id' => $f['siswaXiiB']->id,
            'pkl_dudi_id' => $dudiA->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-11-30',
            'instruktur_nama' => 'Mentor Alpha',
            'status' => 'aktif',
        ]);

        // Unfiltered export: UTF-8 BOM + sorted by DU/DI (CV Alpha Studio before PT Beta Industri)
        $res = $this->actingAs($viewer)->get(route('pkl.penempatan.export-csv', [
            'semester_id' => $f['semester']->id,
        ]));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csvContent = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
        $lines = array_values(array_filter(array_map('trim', explode("\n", substr($csvContent, 3)))));
        $header = str_getcsv($lines[0], ',', '"', '');
        $this->assertSame(PklExcelService::csvColumns(), $header);
        $this->assertCount(3, $lines);
        $row1 = str_getcsv($lines[1], ',', '"', '');
        $row2 = str_getcsv($lines[2], ',', '"', '');
        $this->assertSame('CV Alpha Studio', $row1[1]);
        $this->assertSame('PT Beta Industri', $row2[1]);

        // Filtered by jurusan PPLG -> only PT Beta Industri row
        $filteredRes = $this->actingAs($admin)->get(route('pkl.penempatan.export-csv', [
            'semester_id' => $f['semester']->id,
            'jurusan_id' => $f['pplg']->id,
        ]));
        $filteredLines = array_values(array_filter(array_map('trim', explode("\n", substr($filteredRes->streamedContent(), 3)))));
        $this->assertCount(2, $filteredLines);
        $this->assertStringContainsString('PT Beta Industri', $filteredLines[1]);

        // Filtered by search -> only Mentor Alpha row
        $searchRes = $this->actingAs($admin)->get(route('pkl.penempatan.export-csv', [
            'semester_id' => $f['semester']->id,
            'search' => 'Mentor Alpha',
        ]));
        $searchLines = array_values(array_filter(array_map('trim', explode("\n", substr($searchRes->streamedContent(), 3)))));
        $this->assertCount(2, $searchLines);
        $this->assertStringContainsString('CV Alpha Studio', $searchLines[1]);
    }
}
