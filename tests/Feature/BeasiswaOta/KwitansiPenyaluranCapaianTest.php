<?php

namespace Tests\Feature\BeasiswaOta;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\BeasiswaOta\Models\Alokasi;
use App\Modules\BeasiswaOta\Models\AlokasiDetail;
use App\Modules\BeasiswaOta\Services\OtaDocumentService;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kepesantrenan\Models\PesantrenHafalanSiswa;
use App\Modules\Kepesantrenan\Models\PesantrenSetoranHafalan;
use App\Modules\Kepesantrenan\Models\QuranSurah;
use App\Modules\Kesiswaan\Models\RombelSiswa;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\NilaiAkhir;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Sistem\Models\School;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KwitansiPenyaluranCapaianTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected TahunAjaran $ta2025;
    protected TahunAjaran $ta2026;
    protected Semester $semGanjil2025;
    protected Semester $semGanjil2026;
    protected Jurusan $jurusan;
    protected Rombel $rombelX;
    protected Rombel $rombelXI;
    protected KelompokMapel $kelA;
    protected Mapel $mapelMat;
    protected Mapel $mapelInd;
    protected Pegawai $guru;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        School::create(School::defaults());

        PengaturanPenilaian::create([
            'bobot_tp' => 40,
            'bobot_nh' => 30,
            'bobot_sts' => 30,
            'nh_default_value' => 100.0,
            'predikat_intervals' => PengaturanPenilaian::defaultIntervals(),
        ]);

        $this->admin = User::factory()->create([
            'username' => 'admin_ota_capaian',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole('Super Admin');

        $this->ta2025 = TahunAjaran::create(['nama' => '2025/2026', 'is_active' => false]);
        $this->ta2026 = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);

        $this->semGanjil2025 = Semester::create([
            'tahun_ajaran_id' => $this->ta2025->id,
            'semester' => 'ganjil',
            'is_active' => false,
        ]);
        $this->semGanjil2026 = Semester::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $this->jurusan = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG']);
        $this->rombelX = Rombel::create([
            'tahun_ajaran_id' => $this->ta2025->id,
            'jurusan_id' => $this->jurusan->id,
            'tingkat' => 'X',
            'nomor_urut' => 1,
            'nama' => 'X PPLG 1',
        ]);
        $this->rombelXI = Rombel::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'jurusan_id' => $this->jurusan->id,
            'tingkat' => 'XI',
            'nomor_urut' => 1,
            'nama' => 'XI PPLG 1',
        ]);

        $this->kelA = KelompokMapel::firstOrCreate(['kode' => 'A'], ['nama' => 'Muatan Umum', 'urutan' => 1]);
        $this->mapelMat = Mapel::create([
            'kode' => 'MAT',
            'nama' => 'Matematika',
            'kelompok' => 'umum',
            'kelompok_mapel_id' => $this->kelA->id,
            'kkm_default' => 75,
            'urutan' => 1,
        ]);
        $this->mapelInd = Mapel::create([
            'kode' => 'BIND',
            'nama' => 'Bahasa Indonesia',
            'kelompok' => 'umum',
            'kelompok_mapel_id' => $this->kelA->id,
            'kkm_default' => 75,
            'urutan' => 2,
        ]);

        $this->guru = Pegawai::create([
            'nama_lengkap' => 'Guru Test',
            'nik' => '1988010120150110',
            'jenis_kelamin' => 'L',
            'status_kepegawaian' => 'gty',
            'is_active' => true,
        ]);
    }

    protected function createSiswa(string $nama, ?Rombel $rombel = null): Siswa
    {
        return Siswa::create([
            'nama' => $nama,
            'nisn' => (string) random_int(1000000000, 9999999999),
            'nipd' => (string) random_int(10000000, 99999999),
            'jk' => 'L',
            'rombel_id' => $rombel?->id ?? $this->rombelXI->id,
            'status' => 'aktif',
            'is_active' => true,
        ]);
    }

    protected function createAlokasi(Siswa $siswa, ?Semester $semester = null, string $nomor = 'OTA-KW-CAP-0001'): Alokasi
    {
        return Alokasi::create([
            'nomor_kwitansi' => $nomor,
            'tipe_alokasi' => 'insidental',
            'siswa_id' => $siswa->id,
            'semester_id' => $semester?->id,
            'tahun_ajaran_id' => $semester?->tahun_ajaran_id,
            'tanggal_alokasi' => now(),
            'total_nominal' => 200000,
        ]);
    }

    protected function createNilaiAkhir(Siswa $siswa, Rombel $rombel, Semester $semester, Mapel $mapel, float $nilai): void
    {
        $pm = PenugasanMengajar::create([
            'pegawai_id' => $this->guru->id,
            'mapel_id' => $mapel->id,
            'rombel_id' => $rombel->id,
            'semester_id' => $semester->id,
            'jp' => 4,
        ]);

        NilaiAkhir::create([
            'siswa_id' => $siswa->id,
            'penugasan_mengajar_id' => $pm->id,
            'nilai_akhir' => $nilai,
        ]);
    }

    public function test_empty_capaian_renders_informative_fallback_and_single_page_pdf(): void
    {
        $siswa = $this->createSiswa('Budi Reguler');
        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-EMPTY');

        $capaian = OtaDocumentService::buildCapaianSiswa($alokasi);
        $this->assertFalse($capaian['hafalan']['has_data']);
        $this->assertSame('Belum ada data hafalan', $capaian['hafalan']['keterangan']);
        $this->assertFalse($capaian['rapor']['has_data']);
        $this->assertSame('Belum ada nilai rapor', $capaian['rapor']['keterangan']);

        $pdf = OtaDocumentService::createKwitansiPenyaluranPdf($alokasi);
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());

        $html = view('beasiswaota::pdf.kwitansi-penyaluran', [
            'school' => School::current(),
            'alokasi' => $alokasi,
            'terbilang' => OtaDocumentService::terbilang(200000) . ' Rupiah',
            'bendaharaNama' => 'Bendahara OTA',
            'kepsekNama' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'titimangsa' => 'Garut, 28 Desember 2026',
            'verifyUrl' => route('beasiswa-ota.v-kwitansi', $alokasi->nomor_kwitansi),
            'qrCodePng' => '',
            'kopPath' => null,
            'capaianSiswa' => $capaian,
        ])->render();

        $this->assertStringContainsString('Capaian Akademik dan Non-Akademik', $html);
        $this->assertStringContainsString('Belum ada data hafalan', $html);
        $this->assertStringContainsString('Belum ada nilai rapor', $html);
    }

    public function test_capaian_hafalan_shows_total_juz_ayat_and_latest_setoran_range(): void
    {
        $siswa = $this->createSiswa('Ahmad Santri');
        QuranSurah::create([
            'nomor_surah' => 67,
            'nama_latin' => 'Al-Mulk',
            'jumlah_ayat' => 30,
        ]);

        for ($ayat = 1; $ayat <= 15; $ayat++) {
            PesantrenHafalanSiswa::create([
                'siswa_id' => $siswa->id,
                'surah_id' => 67,
                'ayat_number' => $ayat,
                'tanggal_hafal' => '2026-12-10',
                'status' => 'lancar',
            ]);
        }

        // Setoran lama
        PesantrenSetoranHafalan::create([
            'siswa_id' => $siswa->id,
            'tanggal' => '2026-12-05',
            'jenis' => 'ziyadah',
            'surah_id' => 67,
            'ayat_awal' => 1,
            'ayat_akhir' => 5,
            'total_ayat' => 5,
            'predikat' => 'mumtaz',
        ]);

        // Setoran terbaru (rentang ayat)
        PesantrenSetoranHafalan::create([
            'siswa_id' => $siswa->id,
            'tanggal' => '2026-12-12',
            'jenis' => 'ziyadah',
            'surah_id' => 67,
            'ayat_awal' => 6,
            'ayat_akhir' => 15,
            'total_ayat' => 10,
            'predikat' => 'jayyid_jiddan',
        ]);

        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-HAF1');
        $capaian = OtaDocumentService::buildCapaianSiswa($alokasi);

        $this->assertTrue($capaian['hafalan']['has_data']);
        $this->assertSame(
            '0,07 Juz (15 Ayat) • Terakhir: QS. Al-Mulk ayat 6-15 (12 Des 2026)',
            $capaian['hafalan']['keterangan']
        );
    }

    public function test_capaian_hafalan_single_ayat_and_fallback_without_setoran(): void
    {
        $siswaA = $this->createSiswa('Santri Ayat Tunggal');
        $siswaB = $this->createSiswa('Santri Tanpa Log Setoran');
        QuranSurah::create([
            'nomor_surah' => 112,
            'nama_latin' => 'Al-Ikhlas',
            'jumlah_ayat' => 4,
        ]);

        PesantrenHafalanSiswa::create([
            'siswa_id' => $siswaA->id,
            'surah_id' => 112,
            'ayat_number' => 1,
            'tanggal_hafal' => '2026-12-01',
            'status' => 'lancar',
        ]);
        PesantrenSetoranHafalan::create([
            'siswa_id' => $siswaA->id,
            'tanggal' => '2026-12-01',
            'jenis' => 'ziyadah',
            'surah_id' => 112,
            'ayat_awal' => 1,
            'ayat_akhir' => 1,
            'total_ayat' => 1,
            'predikat' => 'mumtaz',
        ]);

        PesantrenHafalanSiswa::create([
            'siswa_id' => $siswaB->id,
            'surah_id' => 112,
            'ayat_number' => 2,
            'tanggal_hafal' => '2026-12-03',
            'status' => 'lancar',
        ]);

        $alokasiA = $this->createAlokasi($siswaA, $this->semGanjil2026, 'OTA-KW-CAP-HAF2');
        $capaianA = OtaDocumentService::buildCapaianSiswa($alokasiA);
        $this->assertSame(
            '0,00 Juz (1 Ayat) • Terakhir: QS. Al-Ikhlas ayat 1 (01 Des 2026)',
            $capaianA['hafalan']['keterangan']
        );

        $alokasiB = $this->createAlokasi($siswaB, $this->semGanjil2026, 'OTA-KW-CAP-HAF3');
        $capaianB = OtaDocumentService::buildCapaianSiswa($alokasiB);
        $this->assertSame(
            '0,00 Juz (1 Ayat) • Terakhir: QS. Al-Ikhlas ayat 2 (03 Des 2026)',
            $capaianB['hafalan']['keterangan']
        );
    }

    public function test_rapor_average_uses_alokasi_semester_when_available(): void
    {
        $siswa = $this->createSiswa('Siti Berprestasi', $this->rombelXI);

        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelMat, 88.0);
        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelInd, 85.0);

        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-RAP1');
        $capaian = OtaDocumentService::buildCapaianSiswa($alokasi);

        $this->assertTrue($capaian['rapor']['has_data']);
        $this->assertSame('86,50 (Semester Ganjil 2026/2027)', $capaian['rapor']['keterangan']);
    }

    public function test_rapor_average_falls_back_to_latest_graded_semester_using_historical_rombel(): void
    {
        $siswa = $this->createSiswa('Raka Naik Kelas', $this->rombelXI);
        RombelSiswa::create([
            'tahun_ajaran_id' => $this->ta2025->id,
            'siswa_id' => $siswa->id,
            'rombel_id' => $this->rombelX->id,
        ]);

        // Nilai hanya ada di semester lama (2025/2026 Ganjil, kelas X)
        $this->createNilaiAkhir($siswa, $this->rombelX, $this->semGanjil2025, $this->mapelMat, 80.0);
        $this->createNilaiAkhir($siswa, $this->rombelX, $this->semGanjil2025, $this->mapelInd, 90.0);

        // Alokasi berada di semester baru (2026/2027 Ganjil, kelas XI) yang belum punya nilai
        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-RAP2');
        $alokasi->load('siswa.rombel');

        $capaian = OtaDocumentService::buildCapaianSiswa($alokasi);

        $this->assertTrue($capaian['rapor']['has_data']);
        $this->assertSame('85,00 (Semester Ganjil 2025/2026)', $capaian['rapor']['keterangan']);
        // Pastikan relasi rombel siswa asli tidak termutasi
        $this->assertSame($this->rombelXI->id, $alokasi->siswa->rombel_id);
        $this->assertSame('XI PPLG 1', $alokasi->siswa->rombel->nama);
    }

    public function test_kwitansi_pdf_with_10_detail_rows_and_capaian_fits_single_page(): void
    {
        $siswa = $this->createSiswa('Siswa Banyak Komponen', $this->rombelXI);
        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelMat, 87.5);
        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelInd, 89.5);

        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-10ROWS');
        for ($i = 1; $i <= 10; $i++) {
            AlokasiDetail::create([
                'alokasi_id' => $alokasi->id,
                'nama_komponen' => "Komponen Beasiswa {$i}",
                'jenis_komponen' => 'spp',
                'bulan' => "Bulan {$i}",
                'tahun' => 2026,
                'nominal' => 20000,
            ]);
        }

        $pdf = OtaDocumentService::createKwitansiPenyaluranPdf($alokasi);
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count(), 'Kwitansi dengan 10 baris komponen dan tabel capaian harus muat 1 halaman A4.');

        $this->actingAs($this->admin);
        $response = $this->get(route('beasiswa-ota.cetak.kwitansi', $alokasi->id));
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_public_verification_pages_display_capaian_table(): void
    {
        $siswa = $this->createSiswa('Zaidan Hafidz', $this->rombelXI);
        QuranSurah::create([
            'nomor_surah' => 78,
            'nama_latin' => 'An-Naba',
            'jumlah_ayat' => 40,
        ]);
        PesantrenHafalanSiswa::create([
            'siswa_id' => $siswa->id,
            'surah_id' => 78,
            'ayat_number' => 1,
            'tanggal_hafal' => '2026-12-10',
            'status' => 'lancar',
        ]);
        PesantrenSetoranHafalan::create([
            'siswa_id' => $siswa->id,
            'tanggal' => '2026-12-10',
            'jenis' => 'ziyadah',
            'surah_id' => 78,
            'ayat_awal' => 1,
            'ayat_akhir' => 10,
            'total_ayat' => 10,
            'predikat' => 'mumtaz',
        ]);
        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelMat, 90.0);
        $this->createNilaiAkhir($siswa, $this->rombelXI, $this->semGanjil2026, $this->mapelInd, 86.0);

        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-CAP-PUB');

        foreach (['beasiswa-ota.verifikasi-penyaluran', 'beasiswa-ota.v-kwitansi'] as $routeName) {
            $response = $this->get(route($routeName, $alokasi->nomor_kwitansi));
            $response->assertStatus(200);
            $response->assertSee('Capaian Akademik dan Non-Akademik');
            $response->assertSee('Capaian Hafalan');
            $response->assertSee('Rata-rata Nilai Rapor');
            $response->assertSee('An-Naba ayat 1-10 (10 Des 2026)');
            $response->assertSee('88,00 (Semester Ganjil 2026/2027)');
        }
    }
}
