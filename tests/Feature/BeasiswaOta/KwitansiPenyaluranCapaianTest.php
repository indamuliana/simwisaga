<?php

namespace Tests\Feature\BeasiswaOta;

use App\Models\User;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\KelompokMapel;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\BeasiswaOta\Livewire\PenyaluranIndex;
use App\Modules\BeasiswaOta\Models\Alokasi;
use App\Modules\BeasiswaOta\Models\AlokasiDetail;
use App\Modules\BeasiswaOta\Models\DonasiMasuk;
use App\Modules\BeasiswaOta\Models\Donatur;
use App\Modules\BeasiswaOta\Models\Kelompok;
use App\Modules\BeasiswaOta\Models\KelompokAnggota;
use App\Modules\BeasiswaOta\Models\KomponenBiaya;
use App\Modules\BeasiswaOta\Models\SiswaPenerima;
use App\Modules\BeasiswaOta\Services\OtaDocumentService;
use Livewire\Livewire;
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
        $this->assertSame(0, $capaian['hafalan']['juz_tuntas_count']);
        $this->assertSame(15, $capaian['hafalan']['total_ayat']);
        $this->assertSame('Total: 15 Ayat (Belum mencapai 1 Juz)', $capaian['hafalan']['summary']);
        $this->assertCount(1, $capaian['hafalan']['per_juz']);
        $this->assertSame('Juz 29 (15/431 ayat): QS. Al-Mulk (15 ayat)', $capaian['hafalan']['per_juz'][0]['text']);
        $this->assertSame('Setoran terakhir: QS. Al-Mulk ayat 6-15 (12 Des 2026)', $capaian['hafalan']['latest_setoran']);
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
        $this->assertSame('Total: 1 Ayat (Belum mencapai 1 Juz)', $capaianA['hafalan']['summary']);
        $this->assertSame('Juz 30 (1/564 ayat): QS. Al-Ikhlas (1 ayat)', $capaianA['hafalan']['per_juz'][0]['text']);
        $this->assertSame('Setoran terakhir: QS. Al-Ikhlas ayat 1 (01 Des 2026)', $capaianA['hafalan']['latest_setoran']);

        $alokasiB = $this->createAlokasi($siswaB, $this->semGanjil2026, 'OTA-KW-CAP-HAF3');
        $capaianB = OtaDocumentService::buildCapaianSiswa($alokasiB);
        $this->assertSame('Total: 1 Ayat (Belum mencapai 1 Juz)', $capaianB['hafalan']['summary']);
        $this->assertSame('Juz 30 (1/564 ayat): QS. Al-Ikhlas (1 ayat)', $capaianB['hafalan']['per_juz'][0]['text']);
        $this->assertSame('Setoran terakhir: QS. Al-Ikhlas ayat 2 (03 Des 2026)', $capaianB['hafalan']['latest_setoran']);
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
            $response->assertSee('Total: 1 Ayat (Belum mencapai 1 Juz)');
            $response->assertSee('Juz 30 (1/564 ayat): QS. An-Naba (1 ayat)');
            $response->assertSee('Setoran terakhir: QS. An-Naba ayat 1-10 (10 Des 2026)');
            $response->assertSee('88,00 (Semester Ganjil 2026/2027)');
        }
    }

    public function test_format_detail_periode_for_legacy_null_bulan_and_semester_ranges(): void
    {
        $siswa = $this->createSiswa('Siswa DSP Legacy', $this->rombelXI);
        $semGenap2026 = Semester::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'semester' => 'genap',
            'is_active' => false,
        ]);

        // 1. Semester Ganjil 2026/2027 dengan bulan = null (data lama)
        $alokasiGanjil = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-DSP-GANJIL');
        $dspGanjil = AlokasiDetail::create([
            'alokasi_id' => $alokasiGanjil->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => 2026,
            'nominal' => 200000,
        ]);
        $lainnyaGanjil = AlokasiDetail::create([
            'alokasi_id' => $alokasiGanjil->id,
            'jenis_komponen' => 'lainnya',
            'nama_komponen' => 'Seragam',
            'bulan' => null,
            'tahun' => null,
            'nominal' => 150000,
        ]);
        $sppGanjil = AlokasiDetail::create([
            'alokasi_id' => $alokasiGanjil->id,
            'jenis_komponen' => 'spp',
            'nama_komponen' => 'SPP Bulanan',
            'bulan' => 'Juli',
            'tahun' => 2026,
            'nominal' => 200000,
        ]);
        $rangeAlreadySet = AlokasiDetail::create([
            'alokasi_id' => $alokasiGanjil->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP Baru',
            'bulan' => 'Juli - Desember',
            'tahun' => 2026,
            'nominal' => 100000,
        ]);

        $this->assertSame('Juli - Desember 2026', OtaDocumentService::formatDetailPeriode($dspGanjil, $alokasiGanjil));
        $this->assertSame('Juli - Desember 2026', OtaDocumentService::formatDetailPeriode($lainnyaGanjil, $alokasiGanjil));
        $this->assertSame('Bulan Juli 2026', OtaDocumentService::formatDetailPeriode($sppGanjil, $alokasiGanjil));
        $this->assertSame('Juli - Desember 2026', OtaDocumentService::formatDetailPeriode($rangeAlreadySet, $alokasiGanjil));

        // Pastikan tampil di PDF kwitansi (dan tetap 1 halaman) serta halaman verifikasi QR
        $pdf = OtaDocumentService::createKwitansiPenyaluranPdf($alokasiGanjil);
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());

        $html = view('beasiswaota::pdf.kwitansi-penyaluran', [
            'school' => School::current(),
            'alokasi' => $alokasiGanjil->load('details'),
            'terbilang' => OtaDocumentService::terbilang(650000) . ' Rupiah',
            'bendaharaNama' => 'Bendahara OTA',
            'kepsekNama' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'titimangsa' => 'Garut, 28 Desember 2026',
            'verifyUrl' => route('beasiswa-ota.v-kwitansi', $alokasiGanjil->nomor_kwitansi),
            'qrCodePng' => '',
            'kopPath' => null,
        ])->render();

        $this->assertStringContainsString('Juli - Desember 2026', $html);
        $this->assertStringContainsString('Bulan Juli 2026', $html);
        $this->assertStringNotContainsString('Bulan Juli - Desember', $html);

        foreach (['beasiswa-ota.verifikasi-penyaluran', 'beasiswa-ota.v-kwitansi'] as $routeName) {
            $response = $this->get(route($routeName, $alokasiGanjil->nomor_kwitansi));
            $response->assertStatus(200);
            $response->assertSee('Juli - Desember 2026');
            $response->assertSee('Bulan Juli 2026');
            $response->assertDontSee('Bulan Juli - Desember');
        }

        // 2. Semester Genap 2026/2027 (tahun null & tahun 2027)
        $alokasiGenap = $this->createAlokasi($siswa, $semGenap2026, 'OTA-KW-DSP-GENAP');
        $dspGenapNullYear = AlokasiDetail::create([
            'alokasi_id' => $alokasiGenap->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => null,
            'nominal' => 200000,
        ]);
        $dspGenapWithYear = AlokasiDetail::create([
            'alokasi_id' => $alokasiGenap->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => 2027,
            'nominal' => 200000,
        ]);

        $this->assertSame('Januari - Juni 2027', OtaDocumentService::formatDetailPeriode($dspGenapNullYear, $alokasiGenap));
        $this->assertSame('Januari - Juni 2027', OtaDocumentService::formatDetailPeriode($dspGenapWithYear, $alokasiGenap));

        // 3. Fallback tanpa semester_id dari tanggal_alokasi
        $alokasiInsNov = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-DSP-NOV26',
            'tipe_alokasi' => 'insidental',
            'siswa_id' => $siswa->id,
            'semester_id' => null,
            'tanggal_alokasi' => '2026-11-15',
            'total_nominal' => 100000,
        ]);
        $dspInsNov = AlokasiDetail::create([
            'alokasi_id' => $alokasiInsNov->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => null,
            'nominal' => 100000,
        ]);
        $this->assertSame('Juli - Desember 2026', OtaDocumentService::formatDetailPeriode($dspInsNov, $alokasiInsNov));

        $alokasiInsFeb = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-DSP-FEB27',
            'tipe_alokasi' => 'insidental',
            'siswa_id' => $siswa->id,
            'semester_id' => null,
            'tanggal_alokasi' => '2027-02-10',
            'total_nominal' => 100000,
        ]);
        $dspInsFeb = AlokasiDetail::create([
            'alokasi_id' => $alokasiInsFeb->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => null,
            'nominal' => 100000,
        ]);
        $this->assertSame('Januari - Juni 2027', OtaDocumentService::formatDetailPeriode($dspInsFeb, $alokasiInsFeb));
    }

    public function test_penyaluran_index_sets_semester_month_range_for_dsp(): void
    {
        $this->actingAs($this->admin);

        $semGenap2026 = Semester::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'semester' => 'genap',
            'is_active' => false,
        ]);
        $siswa = $this->createSiswa('Siswa Form DSP', $this->rombelXI);
        $kelompok = Kelompok::create([
            'kode_kelompok' => 'KLP-DSP-TEST',
            'nama_kelompok' => 'Kelompok DSP Test',
            'target_nominal' => 200000,
            'is_aktif' => true,
        ]);
        $penerima = SiswaPenerima::create([
            'siswa_id' => $siswa->id,
            'kelompok_id' => $kelompok->id,
            'status' => 'aktif',
            'tanggal_mulai' => now()->toDateString(),
        ]);
        KomponenBiaya::create([
            'siswa_penerima_id' => $penerima->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'nominal_per_bulan' => null,
            'total_target_semester' => 200000,
        ]);

        // Riwayat alokasi lama dengan bulan = null
        $alokasiLama = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-DSP-RIWAYAT');
        AlokasiDetail::create([
            'alokasi_id' => $alokasiLama->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => 2026,
            'nominal' => 200000,
        ]);

        $lw = Livewire::test(PenyaluranIndex::class)
            ->set('rutinSemesterId', $this->semGanjil2026->id)
            ->set('rutinKelompokId', $kelompok->id);

        $detailsGanjil = $lw->get('rutinDetails');
        $this->assertSame('Juli - Desember', $detailsGanjil[0]['bulan']);
        $this->assertSame(2026, $detailsGanjil[0]['tahun']);
        $lw->assertSee('Juli - Desember 2026')
            ->assertDontSee('Bulan Juli - Desember');

        $lw->set('rutinSemesterId', $semGenap2026->id);
        $detailsGenap = $lw->get('rutinDetails');
        $this->assertSame('Januari - Juni', $detailsGenap[0]['bulan']);
        $this->assertSame(2027, $detailsGenap[0]['tahun']);
        $lw->assertSee('Januari - Juni 2027')
            ->assertDontSee('Bulan Januari - Juni');

        $lw->set('activeTab', 'riwayat')
            ->assertSee('Cicilan DSP (Juli - Desember 2026)');
    }

    public function test_donasi_masuk_table_on_kwitansi_pdf_aggregates_per_semester_and_sits_above_penyaluran(): void
    {
        $siswa = $this->createSiswa('Siswa Rutin Donasi', $this->rombelXI);
        $semGenap2026 = Semester::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'semester' => 'genap',
            'is_active' => false,
        ]);
        $kelompok = Kelompok::create([
            'kode_kelompok' => 'KLP-DON-KW',
            'nama_kelompok' => 'Kelompok Kwitansi Donasi',
            'target_nominal' => 1500000,
            'is_aktif' => true,
        ]);

        $donaturA = Donatur::create(['nama' => 'Ahmad Donatur', 'tipe' => 'rutin', 'is_aktif' => true]);
        $donaturB = Donatur::create(['nama' => 'Budi Donatur', 'tipe' => 'rutin', 'is_aktif' => true]);
        $donaturC = Donatur::create(['nama' => 'Citra Donatur', 'tipe' => 'rutin', 'is_aktif' => true]);

        KelompokAnggota::create(['kelompok_id' => $kelompok->id, 'donatur_id' => $donaturA->id, 'nominal_komitmen' => 100000]);
        KelompokAnggota::create(['kelompok_id' => $kelompok->id, 'donatur_id' => $donaturB->id, 'nominal_komitmen' => 150000]);
        KelompokAnggota::create(['kelompok_id' => $kelompok->id, 'donatur_id' => $donaturC->id, 'nominal_komitmen' => 100000]);

        // Donatur A: 2 kali transaksi di Semester Ganjil 2026/2027 (3 + 3 = 6 bulan, Rp 600.000)
        DonasiMasuk::create([
            'donatur_id' => $donaturA->id,
            'kelompok_id' => $kelompok->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tipe_donatur' => 'rutin',
            'tanggal_donasi' => '2026-07-10',
            'nominal' => 300000,
            'periode_bulan' => ['2026-07', '2026-08', '2026-09'],
            'jumlah_bulan' => 3,
        ]);
        DonasiMasuk::create([
            'donatur_id' => $donaturA->id,
            'kelompok_id' => $kelompok->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tipe_donatur' => 'rutin',
            'tanggal_donasi' => '2026-10-10',
            'nominal' => 300000,
            'periode_bulan' => ['2026-10', '2026-11', '2026-12'],
            'jumlah_bulan' => 3,
        ]);

        // Donatur B: bayar 12 bulan sekaligus (porsi Ganjil 6 bulan Rp 900.000, porsi Genap 6 bulan Rp 900.000)
        DonasiMasuk::create([
            'donatur_id' => $donaturB->id,
            'kelompok_id' => $kelompok->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tipe_donatur' => 'rutin',
            'tanggal_donasi' => '2026-07-05',
            'nominal' => 1800000,
            'periode_bulan' => [
                '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12',
                '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06',
            ],
            'jumlah_bulan' => 12,
        ]);

        // Donatur C: hanya bayar Semester Genap 2026/2027 (6 bulan, Rp 600.000)
        DonasiMasuk::create([
            'donatur_id' => $donaturC->id,
            'kelompok_id' => $kelompok->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tipe_donatur' => 'rutin',
            'tanggal_donasi' => '2027-01-10',
            'nominal' => 600000,
            'periode_bulan' => ['2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06'],
            'jumlah_bulan' => 6,
        ]);

        // Kwitansi Semester Ganjil
        $alokasiGanjil = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-DON-GANJIL',
            'tipe_alokasi' => 'rutin_semester',
            'kelompok_id' => $kelompok->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $this->semGanjil2026->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tanggal_alokasi' => '2026-12-20',
            'total_nominal' => 1500000,
        ]);
        AlokasiDetail::create([
            'alokasi_id' => $alokasiGanjil->id,
            'jenis_komponen' => 'spp',
            'nama_komponen' => 'SPP Bulanan',
            'bulan' => 'Juli',
            'tahun' => 2026,
            'nominal' => 1500000,
        ]);

        $rekapGanjil = OtaDocumentService::buildDonasiMasukKelompok($alokasiGanjil);
        $this->assertSame('Juli - Desember 2026', $rekapGanjil['periode_label']);
        $this->assertCount(2, $rekapGanjil['rows']);
        $this->assertSame('Ahmad Donatur', $rekapGanjil['rows'][0]['nama_donatur']);
        $this->assertEquals(100000.0, $rekapGanjil['rows'][0]['besaran_bulanan']);
        $this->assertSame(6, $rekapGanjil['rows'][0]['jumlah_bulan']);
        $this->assertEquals(600000.0, $rekapGanjil['rows'][0]['total']);
        $this->assertSame('Budi Donatur', $rekapGanjil['rows'][1]['nama_donatur']);
        $this->assertEquals(150000.0, $rekapGanjil['rows'][1]['besaran_bulanan']);
        $this->assertSame(6, $rekapGanjil['rows'][1]['jumlah_bulan']);
        $this->assertEquals(900000.0, $rekapGanjil['rows'][1]['total']);
        $this->assertEquals(1500000.0, $rekapGanjil['total']);

        // Render HTML kwitansi Ganjil & cek posisi di atas tabel penyaluran
        $html = view('beasiswaota::pdf.kwitansi-penyaluran', [
            'school' => School::current(),
            'alokasi' => $alokasiGanjil->load('details'),
            'terbilang' => OtaDocumentService::terbilang(1500000) . ' Rupiah',
            'bendaharaNama' => 'Bendahara OTA',
            'kepsekNama' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'titimangsa' => 'Garut, 20 Desember 2026',
            'verifyUrl' => route('beasiswa-ota.v-kwitansi', $alokasiGanjil->nomor_kwitansi),
            'qrCodePng' => '',
            'kopPath' => null,
            'donasiMasukKelompok' => $rekapGanjil,
        ])->render();

        $this->assertStringContainsString('Data Donasi Masuk', $html);
        $this->assertStringContainsString('Nama Donatur', $html);
        $this->assertStringContainsString('Besaran Bulanan', $html);
        $this->assertStringContainsString('Jumlah Bulan', $html);
        $this->assertStringContainsString('TOTAL DONASI MASUK:', $html);
        $this->assertStringContainsString('Ahmad Donatur', $html);
        $this->assertStringContainsString('Budi Donatur', $html);
        $this->assertStringNotContainsString('Citra Donatur', $html);
        $this->assertStringContainsString('Rincian Penyaluran Beasiswa', $html);
        $this->assertLessThan(strpos($html, '<th>Komponen</th>'), strpos($html, 'Data Donasi Masuk'));

        // Pastikan PDF berhasil dirender & route cetak return 200 PDF
        $pdf = OtaDocumentService::createKwitansiPenyaluranPdf($alokasiGanjil);
        $this->assertGreaterThanOrEqual(1, $pdf->getDomPDF()->getCanvas()->get_page_count());

        $this->actingAs($this->admin);
        $response = $this->get(route('beasiswa-ota.cetak.kwitansi', $alokasiGanjil->id));
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');

        // Halaman publik verifikasi QR tidak boleh menampilkan tabel Data Donasi Masuk / nama donatur
        foreach (['beasiswa-ota.verifikasi-penyaluran', 'beasiswa-ota.v-kwitansi'] as $routeName) {
            $pubResp = $this->get(route($routeName, $alokasiGanjil->nomor_kwitansi));
            $pubResp->assertStatus(200);
            $pubResp->assertDontSee('Data Donasi Masuk');
            $pubResp->assertDontSee('Ahmad Donatur');
            $pubResp->assertDontSee('Budi Donatur');
        }

        // Kwitansi Semester Genap: Donatur B (porsi 6 bln Rp 900.000) + Donatur C (6 bln Rp 600.000)
        $alokasiGenap = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-DON-GENAP',
            'tipe_alokasi' => 'rutin_semester',
            'kelompok_id' => $kelompok->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $semGenap2026->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tanggal_alokasi' => '2027-02-20',
            'total_nominal' => 1500000,
        ]);
        $rekapGenap = OtaDocumentService::buildDonasiMasukKelompok($alokasiGenap);
        $this->assertSame('Januari - Juni 2027', $rekapGenap['periode_label']);
        $this->assertCount(2, $rekapGenap['rows']);
        $this->assertSame('Budi Donatur', $rekapGenap['rows'][0]['nama_donatur']);
        $this->assertEquals(900000.0, $rekapGenap['rows'][0]['total']);
        $this->assertSame('Citra Donatur', $rekapGenap['rows'][1]['nama_donatur']);
        $this->assertEquals(600000.0, $rekapGenap['rows'][1]['total']);
        $this->assertEquals(1500000.0, $rekapGenap['total']);
    }

    public function test_donasi_masuk_table_handles_legacy_12_month_and_hides_on_incidental(): void
    {
        $siswa = $this->createSiswa('Siswa Legacy Donasi', $this->rombelXI);
        $semGenap2026 = Semester::create([
            'tahun_ajaran_id' => $this->ta2026->id,
            'semester' => 'genap',
            'is_active' => false,
        ]);
        $kelompok = Kelompok::create([
            'kode_kelompok' => 'KLP-DON-LEG',
            'nama_kelompok' => 'Kelompok Legacy Donasi',
            'target_nominal' => 1200000,
            'is_aktif' => true,
        ]);
        $donatur = Donatur::create(['nama' => 'Dedi Legacy', 'tipe' => 'rutin', 'is_aktif' => true]);

        DonasiMasuk::create([
            'donatur_id' => $donatur->id,
            'kelompok_id' => $kelompok->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tipe_donatur' => 'rutin',
            'tanggal_donasi' => '2026-07-01',
            'nominal' => 1200000,
            'periode_bulan' => null,
            'jumlah_bulan' => 12,
        ]);

        $alokasiGanjil = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-LEG-GANJIL',
            'tipe_alokasi' => 'rutin_semester',
            'kelompok_id' => $kelompok->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $this->semGanjil2026->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tanggal_alokasi' => '2026-12-01',
            'total_nominal' => 600000,
        ]);
        $rekapGanjil = OtaDocumentService::buildDonasiMasukKelompok($alokasiGanjil);
        $this->assertCount(1, $rekapGanjil['rows']);
        $this->assertSame(6, $rekapGanjil['rows'][0]['jumlah_bulan']);
        $this->assertEquals(100000.0, $rekapGanjil['rows'][0]['besaran_bulanan']);
        $this->assertEquals(600000.0, $rekapGanjil['rows'][0]['total']);

        $alokasiGenap = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-LEG-GENAP',
            'tipe_alokasi' => 'rutin_semester',
            'kelompok_id' => $kelompok->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $semGenap2026->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tanggal_alokasi' => '2027-02-01',
            'total_nominal' => 600000,
        ]);
        $rekapGenap = OtaDocumentService::buildDonasiMasukKelompok($alokasiGenap);
        $this->assertCount(1, $rekapGenap['rows']);
        $this->assertSame(6, $rekapGenap['rows'][0]['jumlah_bulan']);
        $this->assertEquals(600000.0, $rekapGenap['rows'][0]['total']);

        // Alokasi insidental: tabel disembunyikan
        $alokasiIns = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-INS-HIDE');
        $rekapIns = OtaDocumentService::buildDonasiMasukKelompok($alokasiIns);
        $this->assertEmpty($rekapIns['rows']);

        $htmlIns = view('beasiswaota::pdf.kwitansi-penyaluran', [
            'school' => School::current(),
            'alokasi' => $alokasiIns->load('details'),
            'terbilang' => OtaDocumentService::terbilang(200000) . ' Rupiah',
            'bendaharaNama' => 'Bendahara OTA',
            'kepsekNama' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'titimangsa' => 'Garut, 28 Desember 2026',
            'verifyUrl' => route('beasiswa-ota.v-kwitansi', $alokasiIns->nomor_kwitansi),
            'qrCodePng' => '',
            'kopPath' => null,
            'donasiMasukKelompok' => $rekapIns,
        ])->render();

        $this->assertStringNotContainsString('Data Donasi Masuk', $htmlIns);
        $this->assertStringNotContainsString('TOTAL DONASI MASUK:', $htmlIns);
    }

    public function test_rincian_penyaluran_allows_page_break_and_repeats_table_header(): void
    {
        $siswa = $this->createSiswa('Siswa Multi Halaman', $this->rombelXI);
        $kelompok = Kelompok::create([
            'kode_kelompok' => 'KLP-MULTI-PAGE',
            'nama_kelompok' => 'Kelompok Multi Halaman',
            'target_nominal' => 2000000,
            'is_aktif' => true,
        ]);

        // 28 donatur agar Data Donasi Masuk mendorong Rincian Penyaluran benar-benar terpotong di tengah ke halaman 2
        for ($d = 1; $d <= 28; $d++) {
            $donatur = Donatur::create([
                'nama' => "Donatur Multi {$d}",
                'tipe' => 'rutin',
                'is_aktif' => true,
            ]);
            KelompokAnggota::create([
                'kelompok_id' => $kelompok->id,
                'donatur_id' => $donatur->id,
                'nominal_komitmen' => 50000,
            ]);
            DonasiMasuk::create([
                'donatur_id' => $donatur->id,
                'kelompok_id' => $kelompok->id,
                'tahun_ajaran_id' => $this->ta2026->id,
                'tipe_donatur' => 'rutin',
                'tanggal_donasi' => '2026-07-10',
                'nominal' => 300000,
                'periode_bulan' => ['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'],
                'jumlah_bulan' => 6,
            ]);
        }

        $alokasi = Alokasi::create([
            'nomor_kwitansi' => 'OTA-KW-MULTI-PAGE',
            'tipe_alokasi' => 'rutin_semester',
            'kelompok_id' => $kelompok->id,
            'siswa_id' => $siswa->id,
            'semester_id' => $this->semGanjil2026->id,
            'tahun_ajaran_id' => $this->ta2026->id,
            'tanggal_alokasi' => '2026-12-28',
            'total_nominal' => 2000000,
        ]);

        // 6 bulan SPP + 6 bulan Asrama + 1 Cicilan DSP (+ baris ekstra agar pasti melintasi batas halaman)
        foreach (['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $bulan) {
            AlokasiDetail::create([
                'alokasi_id' => $alokasi->id,
                'jenis_komponen' => 'spp',
                'nama_komponen' => 'SPP Bulanan',
                'bulan' => $bulan,
                'tahun' => 2026,
                'nominal' => 200000,
            ]);
        }
        foreach (['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $bulan) {
            AlokasiDetail::create([
                'alokasi_id' => $alokasi->id,
                'jenis_komponen' => 'asrama',
                'nama_komponen' => 'Asrama Bulanan',
                'bulan' => $bulan,
                'tahun' => 2026,
                'nominal' => 100000,
            ]);
        }
        AlokasiDetail::create([
            'alokasi_id' => $alokasi->id,
            'jenis_komponen' => 'dsp',
            'nama_komponen' => 'Cicilan DSP',
            'bulan' => null,
            'tahun' => 2026,
            'nominal' => 200000,
        ]);

        $html = view('beasiswaota::pdf.kwitansi-penyaluran', [
            'school' => School::current(),
            'alokasi' => $alokasi->load('details'),
            'terbilang' => OtaDocumentService::terbilang(2000000) . ' Rupiah',
            'bendaharaNama' => 'Bendahara OTA',
            'kepsekNama' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'titimangsa' => 'Garut, 28 Desember 2026',
            'verifyUrl' => route('beasiswa-ota.v-kwitansi', $alokasi->nomor_kwitansi),
            'qrCodePng' => '',
            'kopPath' => null,
        ])->render();

        $this->assertMatchesRegularExpression('/\.kop-image\s*\{[^}]*width:\s*100%;/s', $html);
        $this->assertMatchesRegularExpression('/\.kop-image\s*\{[^}]*height:\s*auto;/s', $html);
        $this->assertDoesNotMatchRegularExpression('/\.kop-image\s*\{[^}]*max-height:/s', $html);
        $this->assertMatchesRegularExpression('/\.content-table\s*\{[^}]*page-break-inside:\s*auto;/s', $html);
        $this->assertMatchesRegularExpression('/\.content-table\s+thead\s*\{[^}]*display:\s*table-header-group;/s', $html);
        $this->assertMatchesRegularExpression('/\.section-title\s*\{[^}]*page-break-after:\s*avoid;/s', $html);
        $this->assertMatchesRegularExpression('/\.capaian-table\s*\{[^}]*page-break-inside:\s*avoid;/s', $html);

        $pdf = OtaDocumentService::createKwitansiPenyaluranPdf($alokasi);
        $domPdf = $pdf->getDomPDF();
        $domPdf->render();

        $pageCount = $domPdf->getCanvas()->get_page_count();
        $this->assertGreaterThanOrEqual(2, $pageCount);

        // Pastikan header tabel (Komponen) benar-benar berulang di output PDF (lebih dari 1 kemunculan di stream halaman)
        $rawPdf = $domPdf->output();
        $headerOccurrences = 0;
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $rawPdf, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                $content = $decoded !== false ? $decoded : $stream;
                $headerOccurrences += substr_count($content, '(KOMPONEN)');
            }
        }
        $this->assertGreaterThanOrEqual(
            2,
            $headerOccurrences,
            "Header tabel KOMPONEN harus berulang di halaman lanjutan (terdeteksi {$headerOccurrences} kali pada {$pageCount} halaman)."
        );
    }

    public function test_capaian_hafalan_detailed_per_juz_with_completed_and_partial_juz(): void
    {
        $siswa = $this->createSiswa('Hafidz Rinci', $this->rombelXI);

        QuranSurah::create(['nomor_surah' => 1, 'nama_latin' => 'Al-Fatihah', 'jumlah_ayat' => 7]);
        QuranSurah::create(['nomor_surah' => 2, 'nama_latin' => 'Al-Baqarah', 'jumlah_ayat' => 286]);
        QuranSurah::create(['nomor_surah' => 78, 'nama_latin' => "An-Naba'", 'jumlah_ayat' => 40]);
        QuranSurah::create(['nomor_surah' => 112, 'nama_latin' => 'Al-Ikhlas', 'jumlah_ayat' => 4]);

        $now = now()->toDateTimeString();
        $rows = [];
        // Tuntas Juz 1: Al-Fatihah 1-7 + Al-Baqarah 1-141 (148 ayat)
        for ($a = 1; $a <= 7; $a++) {
            $rows[] = ['siswa_id' => $siswa->id, 'surah_id' => 1, 'ayat_number' => $a, 'tanggal_hafal' => '2026-10-01', 'status' => 'lancar', 'created_at' => $now, 'updated_at' => $now];
        }
        for ($a = 1; $a <= 141; $a++) {
            $rows[] = ['siswa_id' => $siswa->id, 'surah_id' => 2, 'ayat_number' => $a, 'tanggal_hafal' => '2026-11-01', 'status' => 'lancar', 'created_at' => $now, 'updated_at' => $now];
        }
        // Sebagian Juz 2: Al-Baqarah 142-161 (20 ayat)
        for ($a = 142; $a <= 161; $a++) {
            $rows[] = ['siswa_id' => $siswa->id, 'surah_id' => 2, 'ayat_number' => $a, 'tanggal_hafal' => '2026-11-20', 'status' => 'lancar', 'created_at' => $now, 'updated_at' => $now];
        }
        // Sebagian Juz 30: An-Naba' 1-40 + Al-Ikhlas 1-4 (44 ayat)
        for ($a = 1; $a <= 40; $a++) {
            $rows[] = ['siswa_id' => $siswa->id, 'surah_id' => 78, 'ayat_number' => $a, 'tanggal_hafal' => '2026-12-01', 'status' => 'lancar', 'created_at' => $now, 'updated_at' => $now];
        }
        for ($a = 1; $a <= 4; $a++) {
            $rows[] = ['siswa_id' => $siswa->id, 'surah_id' => 112, 'ayat_number' => $a, 'tanggal_hafal' => '2026-12-10', 'status' => 'lancar', 'created_at' => $now, 'updated_at' => $now];
        }
        PesantrenHafalanSiswa::insert($rows);

        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-HAF-RINCI');
        $capaian = OtaDocumentService::buildCapaianSiswa($alokasi);

        $this->assertTrue($capaian['hafalan']['has_data']);
        $this->assertSame(1, $capaian['hafalan']['juz_tuntas_count']);
        $this->assertSame(212, $capaian['hafalan']['total_ayat']);
        $this->assertSame('Total: 1 Juz Tuntas (212 Ayat)', $capaian['hafalan']['summary']);
        $this->assertCount(3, $capaian['hafalan']['per_juz']);
        $this->assertSame('Juz 1: Tuntas (148 ayat)', $capaian['hafalan']['per_juz'][0]['text']);
        $this->assertSame('Juz 2 (20/111 ayat): QS. Al-Baqarah (20 ayat)', $capaian['hafalan']['per_juz'][1]['text']);
        $this->assertSame("Juz 30 (44/564 ayat): QS. An-Naba' (40 ayat), QS. Al-Ikhlas (4 ayat)", $capaian['hafalan']['per_juz'][2]['text']);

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

        $this->assertStringContainsString('Total: 1 Juz Tuntas (212 Ayat)', $html);
        $this->assertStringContainsString('Juz 1: Tuntas (148 ayat)', $html);
        $this->assertStringContainsString('Juz 2 (20/111 ayat): QS. Al-Baqarah (20 ayat)', $html);
        $this->assertStringContainsString('QS. An-Naba&#039; (40 ayat), QS. Al-Ikhlas (4 ayat)', $html);

        $pubResp = $this->get(route('beasiswa-ota.v-kwitansi', $alokasi->nomor_kwitansi));
        $pubResp->assertStatus(200);
        $pubResp->assertSee('Total: 1 Juz Tuntas (212 Ayat)');
        $pubResp->assertSee('Juz 1: Tuntas (148 ayat)');
        $pubResp->assertSee('Juz 2 (20/111 ayat): QS. Al-Baqarah (20 ayat)');
    }

    public function test_kwitansi_pdf_uses_formal_black_text_colors(): void
    {
        $siswa = $this->createSiswa('Siswa Hitam Formal', $this->rombelXI);
        $alokasi = $this->createAlokasi($siswa, $this->semGanjil2026, 'OTA-KW-HITAM-01');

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
        ])->render();

        $this->assertMatchesRegularExpression('/body\s*\{[^}]*color:\s*#000000;/s', $html);

        foreach (['#0f172a', '#1e293b', '#334155', '#475569', '#64748b', '#94a3b8'] as $slateColor) {
            $this->assertStringNotContainsString($slateColor, strtolower($html));
        }
    }
}
