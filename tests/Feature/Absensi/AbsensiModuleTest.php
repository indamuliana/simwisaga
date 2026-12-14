<?php

namespace Tests\Feature\Absensi;

use App\Models\User;
use App\Modules\Absensi\Models\AbsensiHarian;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Enums\StatusAbsensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Database\Seeders\RolesSeeder;

class AbsensiModuleTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');
    }

    public function test_halaman_absensi_harian_tampil(): void
    {
        $this->actingAs($this->admin)
            ->get(route('absensi.harian'))
            ->assertOk()
            ->assertSee('Absensi Harian');
    }

    public function test_halaman_absensi_mapel_tampil(): void
    {
        $this->actingAs($this->admin)
            ->get(route('absensi.mapel'))
            ->assertOk()
            ->assertSee('Absensi Mata Pelajaran');
    }

    public function test_halaman_rekap_absensi_tampil(): void
    {
        $this->actingAs($this->admin)
            ->get(route('absensi.rekap'))
            ->assertOk()
            ->assertSee('Rekapitulasi Absensi');
    }

    public function test_absensi_harian_model_dapat_menyimpan_data(): void
    {
        $tahunAjaran = \App\Modules\Akademik\Models\TahunAjaran::create([
            'nama' => '2026/2027',
            'is_active' => true
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'semester' => 'ganjil',
            'is_active' => true
        ]);
        
        $jurusan = \App\Modules\Akademik\Models\Jurusan::create([
            'kode' => 'RPL', 'nama' => 'RPL'
        ]);
        $rombel = Rombel::create([
            'nama' => 'X RPL 1',
            'tingkat' => 'X',
            'jurusan_id' => $jurusan->id,
            'tahun_ajaran_id' => $tahunAjaran->id
        ]);
        $siswa = Siswa::create([
            'nama' => 'Siswa Test',
            'nipd' => '12345',
            'nisn' => '0012345',
            'jk' => 'L',
            'tanggal_lahir' => '2006-01-01',
            'rombel_id' => $rombel->id
        ]);

        $absensi = AbsensiHarian::create([
            'tanggal' => now()->format('Y-m-d'),
            'siswa_id' => $siswa->id,
            'rombel_id' => $rombel->id,
            'semester_id' => $semester->id,
            'status' => StatusAbsensi::ALPA->value,
            'keterangan' => 'Sering bolos',
            'diinput_oleh' => $this->admin->id,
        ]);

        $this->assertDatabaseHas('absensi_harians', [
            'id' => $absensi->id,
            'status' => 'Alpa',
            'keterangan' => 'Sering bolos'
        ]);
        
        $this->assertInstanceOf(StatusAbsensi::class, $absensi->status);
        $this->assertFalse($absensi->status->isHadirStatistik());
    }

    public function test_widget_peringatan_alpa_dapat_dimuat_oleh_wali_kelas_tanpa_error_semester_id(): void
    {
        $tahunAjaran = \App\Modules\Akademik\Models\TahunAjaran::create([
            'nama' => '2026/2027',
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $waliRole = \Spatie\Permission\Models\Role::findOrCreate('Wali Kelas', 'web');
        $waliUser = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $waliUser->assignRole($waliRole);

        $pegawai = \App\Modules\Kepegawaian\Models\Pegawai::create([
            'user_id' => $waliUser->id,
            'nama_lengkap' => 'Guru Wali',
            'is_active' => true,
        ]);

        $jurusan = \App\Modules\Akademik\Models\Jurusan::create([
            'kode' => 'TJKT', 'nama' => 'TJKT',
        ]);
        $rombel = Rombel::create([
            'nama' => 'X TJKT 1',
            'tingkat' => 'X',
            'jurusan_id' => $jurusan->id,
            'tahun_ajaran_id' => $tahunAjaran->id,
            'wali_kelas_id' => $pegawai->id,
        ]);

        \App\Modules\Kepegawaian\Models\PenugasanWaliKelas::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'rombel_id' => $rombel->id,
            'pegawai_id' => $pegawai->id,
        ]);

        \Livewire\Livewire::actingAs($waliUser)
            ->test(\App\Modules\Absensi\Livewire\WidgetPeringatanAlpa::class)
            ->assertOk();
    }

    public function test_kolom_presensi_persen_berada_setelah_rombel_sebelum_h_di_rekap_absensi(): void
    {
        $tahunAjaran = \App\Modules\Akademik\Models\TahunAjaran::create([
            'nama' => '2026/2027',
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
        $jurusan = \App\Modules\Akademik\Models\Jurusan::create([
            'kode' => 'PPLG', 'nama' => 'PPLG',
        ]);
        $rombel = Rombel::create([
            'nama' => 'XI PPLG 2',
            'tingkat' => 'XI',
            'jurusan_id' => $jurusan->id,
            'tahun_ajaran_id' => $tahunAjaran->id,
        ]);
        $siswa = Siswa::create([
            'nama' => 'Budi Santoso',
            'nipd' => '998877',
            'nisn' => '00998877',
            'jk' => 'L',
            'status' => 'aktif',
            'tanggal_lahir' => '2007-05-10',
            'rombel_id' => $rombel->id,
        ]);
        AbsensiHarian::create([
            'tanggal' => '2026-12-07',
            'siswa_id' => $siswa->id,
            'rombel_id' => $rombel->id,
            'semester_id' => $semester->id,
            'status' => StatusAbsensi::HADIR->value,
            'diinput_oleh' => $this->admin->id,
        ]);

        $component = \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Modules\Absensi\Livewire\RekapAbsensiIndex::class)
            ->set('tgl_mulai', '2026-12-07')
            ->set('tgl_selesai', '2026-12-08')
            ->assertOk()
            ->assertSeeInOrder(['Rombel', 'Presensi (%)', 'H', 'S', 'I', 'A', 'Tanggal S', 'Tanggal I', 'Tanggal A'])
            ->assertSeeInOrder(['Budi Santoso', 'XI PPLG 2', '50%']);

        $html = $component->html();
        $this->assertMatchesRegularExpression(
            '/<td[^>]*>\s*XI PPLG 2\s*<\/td>\s*<td[^>]*>.*?50%.*?<\/td>\s*<td[^>]*>\s*1\s*<\/td>/s',
            $html
        );
    }

    public function test_rasio_kop_surat_di_pdf_rekap_absensi_tetap_proporsional(): void
    {
        $dir = public_path('storage/sekolah');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $tmpPath = $dir . '/phpunit_kop_ratio_test.png';
        $img = imagecreatetruecolor(540, 88);
        imagepng($img, $tmpPath);
        imagedestroy($img);

        try {
            $school = \App\Modules\Sistem\Models\School::create([
                'nama' => 'SMK Wikrama 1 Garut',
                'kop_surat_path' => 'sekolah/phpunit_kop_ratio_test.png',
            ]);

            $data = app(\App\Modules\Absensi\Services\RekapAbsensiService::class)->getRekapData([]);
            $data['school'] = $school;

            $pdfBytes = \Barryvdh\DomPDF\Facade\Pdf::loadView('absensi::pdf.rekap-absensi', $data)
                ->setPaper('A4', 'landscape')
                ->output();

            $this->assertStringStartsWith('%PDF-', $pdfBytes);

            preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $streams);
            $matchedRatio = null;
            foreach ($streams[1] as $stream) {
                $uncompressed = @gzuncompress($stream);
                if ($uncompressed && preg_match('/(\d+(?:\.\d+)?)\s+0\s+0\s+(\d+(?:\.\d+)?)\s+[\d.]+\s+[\d.]+\s+cm\s+\/I1 Do/', $uncompressed, $m)) {
                    $matchedRatio = (float) $m[1] / (float) $m[2];
                    break;
                }
            }

            $this->assertNotNull($matchedRatio, 'Dimensi gambar kop surat tidak ditemukan di stream PDF.');
            $this->assertEqualsWithDelta(540 / 88, $matchedRatio, 0.05);
        } finally {
            @unlink($tmpPath);
        }
    }
}
