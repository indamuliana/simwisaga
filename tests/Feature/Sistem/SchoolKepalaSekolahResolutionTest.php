<?php

namespace Tests\Feature\Sistem;

use App\Core\Services\DocumentEngine;
use App\Models\User;
use App\Modules\Absensi\Services\RekapAbsensiService;
use App\Modules\BeasiswaOta\Livewire\OtaSettingIndex;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Sistem\Models\School;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class SchoolKepalaSekolahResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(RolesSeeder::class);

        $this->admin = User::factory()->create([
            'username' => 'admin_kepsek_test',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole(User::SUPER_ADMIN_ROLE);
    }

    public function test_prioritas_pertama_menggunakan_identitas_sekolah_dan_tampil_di_rekap_absensi(): void
    {
        $kepsekUser = User::factory()->create([
            'name' => 'Kepala Sekolah Role User',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $kepsekUser->assignRole('Kepala Sekolah');

        Pegawai::create([
            'user_id' => $kepsekUser->id,
            'nama_lengkap' => 'Nama Dari Pegawai',
            'nip' => '9999999999',
            'is_active' => true,
        ]);

        School::create([
            'nama' => 'SMK Wikrama 1 Garut',
            'kepala_sekolah_nama' => 'Kunedi, S.Si.',
            'kepala_sekolah_nip' => '198001012005011001',
        ]);

        $school = School::current();
        $this->assertSame('Kunedi, S.Si.', $school->resolvedKepalaSekolahNama());
        $this->assertSame('198001012005011001', $school->resolvedKepalaSekolahNip());
        $this->assertSame('Kunedi, S.Si.', $school->kepala_sekolah);
        $this->assertSame('198001012005011001', $school->nip_kepsek);

        $data = app(RekapAbsensiService::class)->getRekapData([]);
        $data['school'] = $school;
        $html = view('absensi::pdf.rekap-absensi', $data)->render();

        $this->assertStringContainsString('Kunedi, S.Si.', $html);
        $this->assertStringContainsString('198001012005011001', $html);
        $this->assertStringNotContainsString('H. Dedik, M.Pd.', $html);

        $response = $this->actingAs($this->admin)->get(route('absensi.rekap.pdf'));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_fallback_ke_pegawai_aktif_dengan_role_kepala_sekolah_saat_identitas_sekolah_kosong(): void
    {
        School::create([
            'nama' => 'SMK Wikrama 1 Garut',
            'kepala_sekolah_nama' => null,
            'kepala_sekolah_nip' => null,
        ]);

        $kepsekUser = User::factory()->create([
            'name' => 'Kunedi',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $kepsekUser->assignRole('Kepala Sekolah');

        Pegawai::create([
            'user_id' => $kepsekUser->id,
            'nama_lengkap' => 'Kunedi',
            'gelar_belakang' => 'S.Si.,Gr',
            'nip' => '198505052010011002',
            'is_active' => true,
        ]);

        $school = School::current();
        $this->assertSame('Kunedi, S.Si.,Gr', $school->resolvedKepalaSekolahNama());
        $this->assertSame('198505052010011002', $school->resolvedKepalaSekolahNip());

        $data = app(RekapAbsensiService::class)->getRekapData([]);
        $data['school'] = $school;
        $html = view('absensi::pdf.rekap-absensi', $data)->render();

        $this->assertStringContainsString('Kunedi, S.Si.,Gr', $html);
        $this->assertStringContainsString('198505052010011002', $html);
        $this->assertStringNotContainsString('H. Dedik, M.Pd.', $html);
    }

    public function test_fallback_ke_user_aktif_tanpa_pegawai_dan_abaikan_yang_nonaktif(): void
    {
        School::create([
            'nama' => 'SMK Wikrama 1 Garut',
            'kepala_sekolah_nama' => '',
            'kepala_sekolah_nip' => '',
        ]);

        $inactiveUser = User::factory()->create([
            'name' => 'Kepsek Lama Nonaktif',
            'is_active' => false,
            'must_change_password' => false,
        ]);
        $inactiveUser->assignRole('Kepala Sekolah');

        Pegawai::create([
            'user_id' => $inactiveUser->id,
            'nama_lengkap' => 'Kepsek Lama Nonaktif',
            'nip' => '000000',
            'is_active' => false,
        ]);

        $activeUser = User::factory()->create([
            'name' => 'Kunedi, S.Si.',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $activeUser->assignRole('Kepala Sekolah');

        $school = School::current();
        $this->assertSame('Kunedi, S.Si.', $school->resolvedKepalaSekolahNama());
        $this->assertSame('-', $school->resolvedKepalaSekolahNip());
    }

    public function test_fallback_akhir_placeholder_titik_saat_semua_kosong(): void
    {
        $school = School::current();

        $this->assertSame('.................................', $school->resolvedKepalaSekolahNama());
        $this->assertSame('-', $school->resolvedKepalaSekolahNip());

        $data = app(RekapAbsensiService::class)->getRekapData([]);
        $data['school'] = $school;
        $html = view('absensi::pdf.rekap-absensi', $data)->render();

        $this->assertStringContainsString('.................................', $html);
        $this->assertStringNotContainsString('H. Dedik, M.Pd.', $html);
    }

    public function test_document_engine_dan_ota_setting_menggunakan_kepala_sekolah_teresolusi(): void
    {
        $this->seed(DocumentTemplateSeeder::class);

        School::create([
            'nama' => 'SMK Wikrama 1 Garut',
            'kepala_sekolah_nama' => 'Kunedi, S.Si.',
            'kepala_sekolah_nip' => '198001012005011001',
        ]);

        $pdf = DocumentEngine::createPdf(
            title: 'UJI SIGNER',
            content: '<p>Konten uji</p>',
            options: ['template_kode' => 'daftar_siswa']
        );
        $this->assertStringStartsWith('%PDF-', $pdf->output());

        $this->actingAs($this->admin);
        Livewire::test(OtaSettingIndex::class)
            ->assertSet('kepsekNama', 'Kunedi, S.Si.')
            ->assertSet('kepsekNip', '198001012005011001');
    }
}
