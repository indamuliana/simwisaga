<?php

namespace Tests\Feature\Rapor;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Rapor\Livewire\CatatanWaliKelasIndex;
use App\Modules\Rapor\Livewire\RaporWikramaIndex;
use App\Modules\Rapor\Models\CatatanWaliKelas;
use App\Modules\Rapor\Services\CatatanWaliKelasGeneratorService;
use App\Modules\Sistem\Models\PeriodeRapor;
use App\Modules\Sistem\Models\School;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatatanWaliKelasGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected TahunAjaran $ta;
    protected Semester $semester;
    protected PeriodeRapor $periode9M1;
    protected Rombel $rombel;
    protected Rayon $rayon;
    protected Siswa $siswa1;
    protected Siswa $siswa2;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        School::create(School::defaults());

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');

        $this->ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $this->semester = Semester::create(['tahun_ajaran_id' => $this->ta->id, 'semester' => 'ganjil', 'is_active' => true]);
        $this->periode9M1 = PeriodeRapor::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester' => 'ganjil',
            'kode' => '9M1',
            'nama' => '9 Minggu Pertama',
            'sebutan' => '9M1',
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-09-15',
            'tanggal_bagi' => '2026-09-20',
            'tempat' => 'Garut',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $jurusan = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG']);
        $this->rombel = Rombel::create([
            'tahun_ajaran_id' => $this->ta->id,
            'jurusan_id' => $jurusan->id,
            'tingkat' => 'X',
            'nomor_urut' => 1,
            'nama' => 'X PPLG 1',
        ]);
        $this->rayon = Rayon::create([
            'nama' => 'Cicurug 1',
            'wilayah_cakupan' => 'Cicurug',
            'pembimbing_nama_manual' => 'Pembimbing Test',
        ]);

        $this->siswa1 = Siswa::create([
            'nama' => 'ALISA SUBARI',
            'nipd' => '12609901',
            'nisn' => '0109990001',
            'rombel_id' => $this->rombel->id,
            'rayon_id' => $this->rayon->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
        $this->siswa2 = Siswa::create([
            'nama' => 'NUR RIFKA SEZILIA',
            'nipd' => '12609902',
            'nisn' => '0109990002',
            'rombel_id' => $this->rombel->id,
            'rayon_id' => $this->rayon->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    private function rec(string $nama, ?float $nilai, float $kkm = 75, ?string $status = null): object
    {
        return (object) [
            'is_seni' => str_starts_with($nama, 'Seni Budaya'),
            'mapel_nama' => $nama,
            'kkm' => $kkm,
            'nilai_akhir' => $nilai,
            'status' => $status,
            'predikat' => $nilai === null ? 'Belum Lengkap' : ($nilai >= 90 ? 'A' : ($nilai >= 80 ? 'B' : 'C')),
            'deskripsi_tertinggi' => '',
            'deskripsi_terendah' => '',
            'deskripsi_manual' => '',
            'narasi_capaian' => '',
            'tps' => collect(),
            'rata_tp' => $nilai,
            'nh' => $nilai,
            'sumatif' => $nilai,
            'kelompok_kode' => 'A',
            'kelompok_nama' => 'Muatan Umum',
            'kelompok_urutan' => 1,
            'mapel_urutan' => 1,
        ];
    }

    private function ekskul(string $nama, string $predikat, bool $isWajib = false): object
    {
        return (object) [
            'ekstrakurikuler' => (object) ['nama' => $nama, 'is_wajib' => $isWajib],
            'nilai_huruf' => $predikat,
            'nilai_angka' => null,
            'deskripsi' => 'Aktif mengikuti kegiatan.',
        ];
    }

    public function test_format_nama_panggilan_handles_abbreviations_and_compound_names(): void
    {
        $gen = app(CatatanWaliKelasGeneratorService::class);
        $this->assertSame('Azka', $gen->formatNamaPanggilan('M. Azka Atsila Agustian'));
        $this->assertSame('Nur Rifka', $gen->formatNamaPanggilan('NUR RIFKA SEZILIA'));
        $this->assertSame('Alisa', $gen->formatNamaPanggilan('ALISA SUBARI'));
        $this->assertSame('Muhammad Alfin', $gen->formatNamaPanggilan('MUHAMMAD ALFIN ALBUKHORI'));
    }

    public function test_generator_adapts_across_profiles_and_never_mentions_wali_kelas(): void
    {
        $gen = app(CatatanWaliKelasGeneratorService::class);

        // 1. Unggul + kehadiran penuh + ekskul sangat baik + prestasi
        $recordsUnggul = collect([
            $this->rec('Informatika', 92),
            $this->rec('Bahasa Inggris', 88),
            $this->rec('Pendidikan Agama Islam dan Budi Pekerti', 85),
            $this->rec('Matematika', 83),
        ]);
        $ekskulsUnggul = collect([
            $this->ekskul('Pramuka (Wajib)', 'Baik', true),
            $this->ekskul('PMR', 'Sangat Baik', false),
        ]);
        $prestasis = collect([
            (object) ['nama_prestasi' => 'Juara Lomba Web Design', 'peringkat' => 'Juara 1', 'tingkat_label' => 'Kabupaten'],
        ]);
        $noteUnggul = $gen->generate($this->siswa1, $recordsUnggul, ['sakit' => 0, 'izin' => 0, 'alpa' => 0], $ekskulsUnggul, $prestasis, $this->semester);
        $this->assertStringContainsString('Ananda Alisa', $noteUnggul);
        $this->assertStringContainsString('Informatika', $noteUnggul);
        $this->assertStringContainsString('Juara Lomba Web Design', $noteUnggul);
        $this->assertStringContainsString('PMR', $noteUnggul);
        $this->assertStringNotContainsString('Wali Kelas', $noteUnggul);
        $this->assertStringNotContainsString('(Wajib)', $noteUnggul);

        // 2. Cukup perlu penguatan (1-2 mapel di bawah KKM)
        $recordsCukup = collect([
            $this->rec('Bahasa Indonesia', 86),
            $this->rec('Informatika', 82),
            $this->rec('Matematika', 68),
            $this->rec('Seni Budaya: Seni Musik', 65),
        ]);
        $noteCukup = $gen->generate($this->siswa2, $recordsCukup, ['sakit' => 1, 'izin' => 0, 'alpa' => 0], collect(), collect(), $this->semester);
        $this->assertStringContainsString('Ananda Nur Rifka', $noteCukup);
        $this->assertStringContainsString('Bahasa Indonesia', $noteCukup);
        $this->assertStringContainsString('Seni Musik', $noteCukup);
        $this->assertStringContainsString('Matematika', $noteCukup);
        $this->assertStringNotContainsString('Wali Kelas', $noteCukup);

        // 3. Mostly incomplete + alpa tinggi
        $recordsInc = collect([
            $this->rec('Informatika', 80),
            $this->rec('Bahasa Indonesia', null, 75, 'belum_lengkap'),
            $this->rec('Matematika', null, 75, 'belum_lengkap'),
            $this->rec('Sejarah', null, 75, 'belum_lengkap'),
        ]);
        $noteInc = $gen->generate($this->siswa1, $recordsInc, ['sakit' => 0, 'izin' => 0, 'alpa' => 4], collect(), collect(), $this->semester);
        $this->assertStringContainsString('4 hari', $noteInc);
        $this->assertStringContainsString('tanpa keterangan', $noteInc);
        $this->assertStringNotContainsString('Wali Kelas', $noteInc);

        // 4. Perlu pendampingan + sakit >= 4 tanpa alpa (tidak boleh memarahi alpa)
        $recordsDamping = collect([
            $this->rec('Informatika', 80),
            $this->rec('Matematika', 60),
            $this->rec('Bahasa Inggris', 62),
            $this->rec('Sejarah', 64),
        ]);
        $noteDamping = $gen->generate(
            $this->siswa1,
            $recordsDamping,
            ['sakit' => 5, 'izin' => 1, 'alpa' => 0],
            collect([$this->ekskul('Basket', 'Kurang Baik', false)]),
            collect(),
            $this->semester,
        );
        $this->assertStringContainsString('5 hari', $noteDamping);
        $this->assertStringNotContainsString('Basket', $noteDamping); // ekskul Kurang Baik tidak dipuji
        $this->assertStringNotContainsString('Wali Kelas', $noteDamping);

        // 5. No data
        $noteEmpty = $gen->generate($this->siswa1, collect(), ['sakit' => 0, 'izin' => 0, 'alpa' => 0], collect(), collect(), $this->semester, $this->periode9M1);
        $this->assertStringContainsString('Ananda Alisa', $noteEmpty);
        $this->assertStringContainsString('periode 9M1', $noteEmpty);
        $this->assertStringNotContainsString('Wali Kelas', $noteEmpty);
    }

    public function test_determinism_and_variation_across_students_and_seeds(): void
    {
        $gen = app(CatatanWaliKelasGeneratorService::class);
        $records = collect([
            $this->rec('Informatika', 88),
            $this->rec('Bahasa Indonesia', 86),
            $this->rec('Matematika', 84),
        ]);
        $ekskuls = collect([$this->ekskul('Pramuka (Wajib)', 'Baik', true)]);

        $a1 = $gen->generate($this->siswa1, $records, ['sakit' => 0, 'izin' => 0, 'alpa' => 0], $ekskuls, collect(), $this->semester, null, 0);
        $a2 = $gen->generate($this->siswa1, $records, ['sakit' => 0, 'izin' => 0, 'alpa' => 0], $ekskuls, collect(), $this->semester, null, 0);
        $this->assertSame($a1, $a2);

        $seedVariants = collect(range(0, 4))
            ->map(fn ($seed) => $gen->generate($this->siswa1, $records, ['sakit' => 0, 'izin' => 0, 'alpa' => 0], $ekskuls, collect(), $this->semester, null, $seed))
            ->unique();
        $this->assertGreaterThanOrEqual(2, $seedVariants->count());

        $classNotes = collect();
        for ($i = 0; $i < 5; $i++) {
            $clone = new Siswa(['nama' => 'ALISA SUBARI']);
            $clone->id = 900 + $i;
            $classNotes->push($gen->generate($clone, $records, ['sakit' => 0, 'izin' => 0, 'alpa' => 0], $ekskuls, collect(), $this->semester));
        }
        $this->assertGreaterThanOrEqual(2, $classNotes->unique()->count());
    }

    public function test_pdf_views_use_auto_note_when_empty_and_respect_manual_override(): void
    {
        $kelompok = KelompokMapel::firstOrCreate(['kode' => 'A'], ['nama' => 'Muatan Umum', 'urutan' => 1]);
        $mapel = Mapel::create(['kode' => 'INFO', 'nama' => 'Informatika', 'kelompok' => 'umum', 'kelompok_mapel_id' => $kelompok->id, 'kkm_default' => 75, 'urutan' => 1]);
        $grouped = collect([
            'A. Muatan Umum' => collect([$this->rec($mapel->nama, 89)]),
        ]);
        $baseData = [
            'siswa' => $this->siswa1->load('rombel', 'rayon'),
            'semester' => $this->semester->load('tahunAjaran'),
            'sekolah' => School::current(),
            'tanggal' => '2026-12-20',
            'periode' => $this->periode9M1,
            'periodMeta' => app(\App\Modules\Rapor\Services\RaporScoreService::class)->getPeriodMeta('9M1'),
            'groupedAcademic' => $grouped,
            'ekskuls' => collect([$this->ekskul('Pramuka (Wajib)', 'Baik', true)]),
            'rekapAbsen' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0, 'sakit_dates' => '-', 'izin_dates' => '-', 'alpa_dates' => '-'],
            'prestasis' => collect(),
        ];

        $pemAutoHtml = view('rapor::pdf.pemerintah-nilai', ['studentsData' => [array_merge($baseData, ['catatan' => ''])]])->render();
        $this->assertStringContainsString('Ananda Alisa', $pemAutoHtml);
        $this->assertStringNotContainsString('Tingkatkan terus semangat belajar dan pertahankan prestasi yang telah diraih.', $pemAutoHtml);

        $wikAutoHtml = view('rapor::pdf.wikrama-nilai', ['studentsData' => [array_merge($baseData, ['catatan' => ''])]])->render();
        $this->assertStringContainsString('Ananda Alisa', $wikAutoHtml);
        $this->assertStringNotContainsString('Peserta didik terus menunjukkan kemajuan belajar dan kedisiplinan yang baik.', $wikAutoHtml);

        $manualText = 'Catatan manual khusus untuk Alisa dari pembimbing.';
        $pemManualHtml = view('rapor::pdf.pemerintah-nilai', ['studentsData' => [array_merge($baseData, ['catatan' => $manualText])]])->render();
        $this->assertStringContainsString($manualText, $pemManualHtml);
        $this->assertStringNotContainsString('Ananda Alisa', $pemManualHtml);
    }

    public function test_catatan_wali_kelas_livewire_hybrid_actions_and_preview(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(CatatanWaliKelasIndex::class)
            ->set('selectedRombelId', $this->rombel->id)
            ->set('selectedPeriodeId', $this->periode9M1->id);

        // Textarea tetap kosong saat DB kosong, namun preview otomatis sudah siap
        $component->assertSet('catatans.' . $this->siswa1->id, '');
        $preview1 = $component->get('autoPreviews.' . $this->siswa1->id);
        $this->assertStringContainsString('Ananda Alisa', (string) $preview1);

        // Buat otomatis untuk siswa 1 & acak variasi
        $component->call('generateAutoCatatan', $this->siswa1->id, false);
        $firstNote = $component->get('catatans.' . $this->siswa1->id);
        $this->assertSame($preview1, $firstNote);

        $component->call('generateAutoCatatan', $this->siswa1->id, true);
        $secondNote = $component->get('catatans.' . $this->siswa1->id);
        $this->assertNotEmpty($secondNote);

        // Generate massal hanya yang kosong: catatan manual siswa 1 tidak tertimpa
        $manualNote = 'Catatan manual tetap utuh.';
        $component->set('catatans.' . $this->siswa1->id, $manualNote)
            ->set('catatans.' . $this->siswa2->id, '')
            ->call('generateBulkAuto', false)
            ->assertSet('catatans.' . $this->siswa1->id, $manualNote);
        $this->assertStringContainsString('Ananda Nur Rifka', (string) $component->get('catatans.' . $this->siswa2->id));

        // Variasi ulang semua menimpa keduanya dan menyimpan ke DB
        $component->call('generateBulkAuto', true);
        $this->assertNotSame($manualNote, $component->get('catatans.' . $this->siswa1->id));
        $component->call('saveCatatan');

        $saved = CatatanWaliKelas::where('siswa_id', $this->siswa1->id)
            ->where('semester_id', $this->semester->id)
            ->where('periode_rapor_id', $this->periode9M1->id)
            ->firstOrFail();
        $this->assertSame($component->get('catatans.' . $this->siswa1->id), $saved->catatan);

        // Preview Rapor Wikrama: siswa 1 manual (is_auto false), siswa 2 kosong jika dihapus (is_auto true)
        CatatanWaliKelas::where('siswa_id', $this->siswa2->id)->delete();
        $previewComp = Livewire::actingAs($this->admin)
            ->test(RaporWikramaIndex::class)
            ->set('selectedRombelId', $this->rombel->id)
            ->set('selectedPeriodeId', $this->periode9M1->id)
            ->call('openPreview', $this->siswa2->id);
        $previewData = $previewComp->viewData('previewData');
        $this->assertTrue((bool) ($previewData['catatan_is_auto'] ?? false));
        $this->assertStringContainsString('Ananda Nur Rifka', (string) ($previewData['catatan'] ?? ''));
    }
}
