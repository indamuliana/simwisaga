<?php

namespace Tests\Feature\Core;

use App\Core\Livewire\ExecutiveSummaryWidget;
use App\Core\Livewire\WidgetAntreanVerifikasi;
use App\Core\Livewire\WidgetUlangTahun;
use App\Core\Support\PermissionSync;
use App\Enums\StatusAbsensi;
use App\Models\User;
use App\Modules\Absensi\Models\AbsensiHarian;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\KalenderPendidikan\Livewire\WidgetUpcomingEvents;
use App\Modules\KalenderPendidikan\Models\KalenderLibur;
use App\Modules\Kepegawaian\Livewire\WidgetKontrakGtk;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kepesantrenan\Livewire\WidgetHafalanDashboard;
use App\Modules\Kepesantrenan\Models\PesantrenHafalanSiswa;
use App\Modules\Kepesantrenan\Models\PesantrenSetoranHafalan;
use App\Modules\Kepesantrenan\Models\QuranSurah;
use App\Modules\Kesiswaan\Models\Program;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Keuangan\Livewire\WidgetKeuanganDashboard;
use App\Modules\Keuangan\Models\PosBiaya;
use App\Modules\Keuangan\Models\Rekening;
use App\Modules\Keuangan\Models\Tagihan;
use App\Modules\Keuangan\Models\Transaksi;
use App\Modules\PortalSiswa\Models\PengajuanBeasiswa;
use App\Modules\PortalSiswa\Models\PengajuanPerbaikanDataSiswa;
use App\Modules\Prestasi\Livewire\WidgetPrestasiTerbaru;
use App\Modules\Prestasi\Models\Prestasi;
use Carbon\Carbon;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardUtamaTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guru;
    protected User $bendahara;
    protected User $siswaRegulerUser;
    protected User $siswaUngUser;
    protected User $ortuUser;
    protected TahunAjaran $ta;
    protected Semester $semester;
    protected Rombel $rombelX;
    protected Rayon $rayonA;
    protected Program $programReg;
    protected Program $programUng;
    protected Siswa $siswaReg;
    protected Siswa $siswaUng;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        PermissionSync::run();

        $this->ta = TahunAjaran::create(['nama' => '2026/2027', 'is_active' => true]);
        $this->semester = Semester::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $jurusan = Jurusan::create(['kode' => 'PPLG', 'nama' => 'PPLG']);
        $this->rombelX = Rombel::create([
            'nama' => 'X PPLG 1',
            'tingkat' => 'X',
            'jurusan_id' => $jurusan->id,
            'tahun_ajaran_id' => $this->ta->id,
        ]);
        $this->rayonA = Rayon::create(['nama' => 'Rayon Garut Kota']);

        $this->programReg = Program::create(['kode' => 'REG', 'nama' => 'Reguler', 'is_active' => true]);
        $this->programUng = Program::create(['kode' => 'UNG', 'nama' => 'Unggulan', 'is_active' => true]);

        $this->admin = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->admin->assignRole('Super Admin');

        $this->guru = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->guru->assignRole('Guru');
        $this->guru->givePermissionTo(['pesantren.hafalan.lihat', 'kepegawaian.pegawai.lihat']);

        $this->bendahara = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->bendahara->assignRole('Bendahara');
        $this->bendahara->givePermissionTo(['keuangan.lihat']);

        \Spatie\Permission\Models\Role::findByName('Siswa', 'web')->syncPermissions([
            'portal_siswa.agenda.lihat',
            'portal_siswa.kehadiran.lihat',
            'portal_siswa.nilai.lihat',
            'portal_siswa.kepesantrenan.lihat',
        ]);

        $this->siswaRegulerUser = User::factory()->create(['username' => '3001', 'is_active' => true, 'must_change_password' => false]);
        $this->siswaRegulerUser->assignRole('Siswa');
        $this->siswaReg = Siswa::create([
            'user_id' => $this->siswaRegulerUser->id,
            'nama' => 'Raka Reguler',
            'nipd' => '3001',
            'nisn' => '003001',
            'jk' => 'L',
            'hp' => '081233330001',
            'status' => 'aktif',
            'rombel_id' => $this->rombelX->id,
            'rayon_id' => $this->rayonA->id,
            'program_id' => $this->programReg->id,
            'tanggal_lahir' => '2008-05-10',
        ]);

        $this->siswaUngUser = User::factory()->create(['username' => '3002', 'is_active' => true, 'must_change_password' => false]);
        $this->siswaUngUser->assignRole('Siswa');
        $this->siswaUng = Siswa::create([
            'user_id' => $this->siswaUngUser->id,
            'nama' => 'Zaid Santri Unggulan',
            'nipd' => '3002',
            'nisn' => '003002',
            'jk' => 'L',
            'hp' => '081233330002',
            'status' => 'aktif',
            'rombel_id' => $this->rombelX->id,
            'rayon_id' => $this->rayonA->id,
            'program_id' => $this->programUng->id,
            'tanggal_lahir' => '2008-05-12',
        ]);

        $this->ortuUser = User::factory()->create(['username' => 'ortu_3001', 'is_active' => true, 'must_change_password' => false]);
        $this->ortuUser->assignRole('Orang Tua');
    }

    public function test_dashboard_utama_tampil_seimbang_untuk_berbagai_role_dan_pintasan_adaptif(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ulang Tahun Pekan Ini')
            ->assertSee('Sorotan Prestasi Terbaru')
            ->assertSee('Dashboard Absensi');

        $this->actingAs($this->siswaRegulerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ulang Tahun Pekan Ini')
            ->assertSee('Sorotan Prestasi Terbaru')
            ->assertSee('Portal Siswa')
            ->assertDontSee('Presensi Harian')
            ->assertDontSee('Nilai Mapel');

        $this->actingAs($this->ortuUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ulang Tahun Pekan Ini')
            ->assertSee('Sorotan Prestasi Terbaru');

        $this->actingAs($this->bendahara)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ulang Tahun Pekan Ini')
            ->assertSee('Sorotan Prestasi Terbaru');
    }

    public function test_executive_summary_widget_filter_kehadiran_seri_dispen_dan_progres_rombel(): void
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        AbsensiHarian::create([
            'tanggal' => $yesterday,
            'siswa_id' => $this->siswaReg->id,
            'rombel_id' => $this->rombelX->id,
            'semester_id' => $this->semester->id,
            'status' => StatusAbsensi::ALPA->value,
        ]);
        AbsensiHarian::create([
            'tanggal' => $today,
            'siswa_id' => $this->siswaReg->id,
            'rombel_id' => $this->rombelX->id,
            'semester_id' => $this->semester->id,
            'status' => StatusAbsensi::DISPEN_CBT_PLH->value,
        ]);

        Livewire::withoutLazyLoading();

        Livewire::actingAs($this->admin)
            ->test(ExecutiveSummaryWidget::class)
            ->assertSee('Tren Kehadiran Siswa')
            ->assertSee('Kepatuhan Absensi Hari Ini')
            ->assertSee('1 siswa belum diabsen')
            ->call('setChartRange', '30d')
            ->assertSet('chartRange', '30d')
            ->set('tingkat', 'X')
            ->assertSet('tingkat', 'X')
            ->set('rombelId', (string) $this->rombelX->id)
            ->assertSet('rombelId', (string) $this->rombelX->id)
            ->call('resetChartFilters')
            ->assertSet('chartRange', '7d')
            ->assertSet('rombelId', '');
    }

    public function test_widget_hafalan_hanya_tampil_untuk_staf_dan_santri_unggulan(): void
    {
        QuranSurah::create([
            'nomor_surah' => 114,
            'nama_latin' => 'An-Nas',
            'nama_arab' => 'الناس',
            'jumlah_ayat' => 6,
            'juz_awal' => 30,
        ]);

        $pegawai = Pegawai::create(['nama_lengkap' => 'Ustadz Penguji', 'is_active' => true]);

        for ($a = 1; $a <= 6; $a++) {
            PesantrenHafalanSiswa::create([
                'siswa_id' => $this->siswaUng->id,
                'surah_id' => 114,
                'ayat_number' => $a,
                'verified_by_id' => $pegawai->id,
                'tanggal_hafal' => now()->toDateString(),
            ]);
        }

        PesantrenSetoranHafalan::create([
            'siswa_id' => $this->siswaUng->id,
            'pegawai_id' => $pegawai->id,
            'tanggal' => now()->toDateString(),
            'jenis' => 'ziyadah',
            'surah_id' => 114,
            'ayat_awal' => 1,
            'ayat_akhir' => 6,
            'total_ayat' => 6,
            'predikat' => 'mumtaz',
        ]);

        // Tampil untuk Guru & Santri Unggulan
        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->guru)
            ->test(WidgetHafalanDashboard::class)
            ->assertSee("Informasi Hafalan Al-Qur'an", false)
            ->assertSee('Zaid Santri Unggulan');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->siswaUngUser)
            ->test(WidgetHafalanDashboard::class)
            ->assertSee("Informasi Hafalan Al-Qur'an", false)
            ->assertSee('Zaid Santri Unggulan');

        // Tersembunyi untuk Siswa Reguler & Orang Tua
        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetHafalanDashboard::class)
            ->assertDontSee("Informasi Hafalan Al-Qur'an", false);

        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->ortuUser)
            ->test(WidgetHafalanDashboard::class)
            ->assertDontSee("Informasi Hafalan Al-Qur'an", false);
    }

    public function test_widget_ulang_tahun_lintas_tahun_filter_tab_dan_privasi_wa(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 29, 9, 0, 0));

        try {
            Pegawai::create([
                'nama_lengkap' => 'Bu Guru Hari Ini',
                'jenis_gtk' => 'Guru',
                'tanggal_lahir' => '1990-12-29', // H+0
                'no_hp' => '081212121212',
                'is_active' => true,
            ]);

            $this->siswaReg->update(['tanggal_lahir' => '2008-01-03']); // H+5 lintas tahun!
            $this->siswaUng->update(['tanggal_lahir' => '2008-01-10']); // H+12 (harus diabaikan)

            // Super Admin: melihat GTK + Siswa, lintas tahun, dan tombol WA
            Livewire::actingAs($this->admin)
                ->test(WidgetUlangTahun::class)
                ->assertSee('Bu Guru Hari Ini')
                ->assertSee('Hari Ini')
                ->assertSee('Raka Reguler')
                ->assertSee('5 hr lagi')
                ->assertDontSee('Zaid Santri Unggulan')
                ->assertSeeHtml('https://wa.me/6281212121212?text=')
                ->call('setTab', 'gtk')
                ->assertSee('Bu Guru Hari Ini')
                ->assertDontSee('Raka Reguler')
                ->call('setTab', 'siswa')
                ->assertSee('Raka Reguler')
                ->assertDontSee('Bu Guru Hari Ini');

            // Akun Siswa: melihat daftar ulang tahun, tapi TIDAK boleh melihat tautan WA
            Livewire::actingAs($this->siswaRegulerUser)
                ->test(WidgetUlangTahun::class)
                ->assertSee('Bu Guru Hari Ini')
                ->assertSee('Raka Reguler')
                ->assertDontSeeHtml('https://wa.me/');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_widget_antrean_keuangan_kontrak_gtk_prestasi_dan_libur_kbm(): void
    {
        // Antrean verifikasi
        PengajuanPerbaikanDataSiswa::create([
            'siswa_id' => $this->siswaReg->id,
            'kategori' => 'biodata',
            'rincian_perubahan' => [],
            'alasan' => 'Perbaikan nama',
            'status' => PengajuanPerbaikanDataSiswa::STATUS_MENUNGGU,
        ]);
        PengajuanBeasiswa::create([
            'siswa_id' => $this->siswaReg->id,
            'jenis_beasiswa' => 'ota',
            'alasan' => 'Bantuan biaya',
            'status' => PengajuanBeasiswa::STATUS_MENUNGGU,
        ]);

        Livewire::actingAs($this->admin)
            ->test(WidgetAntreanVerifikasi::class)
            ->assertSee('Perlu Tindakan')
            ->assertSee('2 menunggu');

        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetAntreanVerifikasi::class)
            ->assertDontSee('Perlu Tindakan');

        // Keuangan
        $pos = PosBiaya::create(['kode' => 'SPP', 'nama' => 'SPP Bulanan', 'tipe' => 'bulanan', 'is_aktif' => true]);
        $rek = Rekening::create(['nama_bank' => 'Kas Utama', 'atas_nama' => 'Bendahara Sekolah', 'is_kas_tunai' => true, 'is_aktif' => true]);
        Transaksi::create([
            'nomor_transaksi' => 'KWT/202611/0001',
            'kode_verifikasi' => 'VER001',
            'siswa_id' => $this->siswaReg->id,
            'user_id' => $this->admin->id,
            'rekening_id' => $rek->id,
            'channel_pembayaran' => 'offline_kasir',
            'total_bayar' => 350000,
            'tanggal_bayar' => now(),
        ]);
        Tagihan::create([
            'kode_tagihan' => 'TAG-001',
            'siswa_id' => $this->siswaReg->id,
            'pos_biaya_id' => $pos->id,
            'tahun_ajaran_id' => $this->ta->id,
            'bulan' => 11,
            'tahun' => 2026,
            'nominal_tagihan' => 500000,
            'nominal_terbayar' => 0,
            'sisa_tagihan' => 500000,
            'status' => 'belum_bayar',
        ]);

        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->bendahara)
            ->test(WidgetKeuanganDashboard::class)
            ->assertSee('350.000')
            ->assertSee('500.000');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetKeuanganDashboard::class)
            ->assertDontSee('Ringkasan Keuangan');

        // Kontrak GTK <= 60 hari
        Pegawai::create([
            'nama_lengkap' => 'Pak Kontrak Segera Habis',
            'jenis_gtk' => 'Guru',
            'habis_kontrak' => now()->addDays(20)->toDateString(),
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(WidgetKontrakGtk::class)
            ->assertSee('Pak Kontrak Segera Habis')
            ->assertSee('20 hr lagi');

        Livewire::actingAs($this->guru)
            ->test(WidgetKontrakGtk::class)
            ->assertSee('Pak Kontrak Segera Habis')
            ->assertSee('20 hr lagi');

        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetKontrakGtk::class)
            ->assertDontSee('Pak Kontrak Segera Habis');

        Livewire::actingAs($this->ortuUser)
            ->test(WidgetKontrakGtk::class)
            ->assertDontSee('Pak Kontrak Segera Habis');

        // Sorotan Prestasi Terbaru (semua akun)
        Prestasi::create([
            'tahun_ajaran_id' => $this->ta->id,
            'semester_id' => $this->semester->id,
            'tipe_peserta' => 'individu',
            'kategori' => 'akademik',
            'penyelenggara_lingkup' => 'luar_sekolah',
            'penyelenggara_nama' => 'Dinas Pendidikan Provinsi',
            'nama_prestasi' => 'Juara LKS Web Tech',
            'tingkat' => 'provinsi',
            'peringkat' => 'Juara 1',
            'tanggal_perolehan' => now()->toDateString(),
            'status_verifikasi' => 'approved',
        ]);

        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetPrestasiTerbaru::class)
            ->assertSee('Juara LKS Web Tech')
            ->assertSee('Juara 1');

        // Libur KBM terdekat di WidgetUpcomingEvents
        KalenderLibur::create([
            'tahun_ajaran_id' => $this->ta->id,
            'nama' => 'Libur Semester Ganjil',
            'tgl_mulai' => now()->addDays(5)->toDateString(),
            'tgl_selesai' => now()->addDays(10)->toDateString(),
            'jenis' => KalenderLibur::JENIS_SEKOLAH,
            'is_kbm_libur' => true,
        ]);

        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetUpcomingEvents::class)
            ->assertSee('Hari Libur KBM Terdekat')
            ->assertSee('Libur Semester Ganjil');
    }

    public function test_widget_dan_pintasan_dashboard_mengikuti_permission_ketat(): void
    {
        $ekskulUser = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $ekskulUser->assignRole('Instruktur Ekskul');

        AbsensiHarian::create([
            'tanggal' => now()->toDateString(),
            'siswa_id' => $this->siswaReg->id,
            'rombel_id' => $this->rombelX->id,
            'semester_id' => $this->semester->id,
            'status' => StatusAbsensi::HADIR->value,
        ]);

        // Akun staf dengan 0 ceklis tidak melihat widget/pintasan berbasis permission maupun Panduan
        $this->actingAs($ekskulUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(ExecutiveSummaryWidget::class)
            ->assertDontSeeLivewire(WidgetHafalanDashboard::class)
            ->assertDontSeeLivewire(WidgetKeuanganDashboard::class)
            ->assertDontSee('Tidak ada antrean verifikasi yang menunggu')
            ->assertDontSee('Buku Panduan')
            ->assertDontSee('Portal Siswa');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(ExecutiveSummaryWidget::class)
            ->assertDontSee('Siswa Aktif');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(WidgetKeuanganDashboard::class)
            ->assertDontSee('Ringkasan Keuangan');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(WidgetHafalanDashboard::class)
            ->assertDontSee("Informasi Hafalan Al-Qur'an", false);

        // Setelah diberi permission spesifik, widget terkait tampil sesuai izinnya
        $ekskulUser->givePermissionTo([
            'dashboard_data.dashboard.lihat',
            'keuangan.lihat',
            'pesantren.rekap.lihat',
            'prestasi.verifikasi',
        ]);

        $ekskulUser = $ekskulUser->fresh();
        $this->actingAs($ekskulUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeLivewire(ExecutiveSummaryWidget::class)
            ->assertSeeLivewire(WidgetHafalanDashboard::class)
            ->assertSeeLivewire(WidgetKeuanganDashboard::class)
            ->assertSee('Perlu Tindakan');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(ExecutiveSummaryWidget::class)
            ->assertSee('Siswa Aktif')
            ->assertSee('Tren Kehadiran Siswa')
            ->assertSee('1 siswa belum diabsen');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(WidgetKeuanganDashboard::class)
            ->assertSee('Ringkasan Keuangan');

        Livewire::withoutLazyLoading();
        Livewire::actingAs($ekskulUser)
            ->test(WidgetHafalanDashboard::class)
            ->assertSee("Informasi Hafalan Al-Qur'an", false);

        // Siswa Reguler dan Orang Tua tetap tidak melihat data internal staf di /dashboard
        $this->actingAs($this->siswaRegulerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(ExecutiveSummaryWidget::class)
            ->assertDontSeeLivewire(WidgetHafalanDashboard::class)
            ->assertDontSeeLivewire(WidgetKeuanganDashboard::class)
            ->assertDontSee('Tidak ada antrean verifikasi yang menunggu');

        $this->actingAs($this->ortuUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(ExecutiveSummaryWidget::class)
            ->assertDontSeeLivewire(WidgetHafalanDashboard::class)
            ->assertDontSeeLivewire(WidgetKeuanganDashboard::class)
            ->assertDontSee('Tidak ada antrean verifikasi yang menunggu');

        Livewire::actingAs($this->siswaRegulerUser)
            ->test(WidgetAntreanVerifikasi::class)
            ->assertDontSee('Perlu Tindakan');

        Livewire::actingAs($this->ortuUser)
            ->test(WidgetAntreanVerifikasi::class)
            ->assertDontSee('Perlu Tindakan');
    }
}
