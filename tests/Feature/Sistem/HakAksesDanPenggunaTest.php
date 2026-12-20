<?php

namespace Tests\Feature\Sistem;

use App\Models\User;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Sistem\Livewire\HakAkses;
use App\Modules\Sistem\Livewire\Pengguna;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HakAksesDanPenggunaTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Role $guruRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);

        $this->admin = User::factory()->create([
            'username' => 'admin_super',
            'must_change_password' => false,
        ]);
        $this->admin->assignRole(User::SUPER_ADMIN_ROLE);

        $this->guruRole = Role::findOrCreate('Guru', 'web');
    }

    public function test_matriks_hak_akses_renders_and_supports_custom_actions_and_bulk_toggles(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(HakAkses::class)
            ->assertOk()
            ->assertSee('Matriks Hak Akses')
            ->assertSee('Aksi Khusus');

        // Select Guru role
        $component->call('selectRole', (string) $this->guruRole->id);

        // Test Select All for Role
        $component->call('selectAllForRole');
        $this->assertNotEmpty($component->get('rolePermissions'));

        // Save
        $component->call('save');
        $this->guruRole->refresh();
        $this->assertGreaterThan(0, $this->guruRole->permissions()->count());

        // Test Clear All
        $component->call('clearAllForRole');
        $this->assertEmpty($component->get('rolePermissions'));
        $component->call('save');
        $this->guruRole->refresh();
        $this->assertEquals(0, $this->guruRole->permissions()->count());
    }

    public function test_pengguna_can_be_created_and_linked_to_pegawai(): void
    {
        $pegawai = Pegawai::create([
            'nama_lengkap' => 'Budi Santoso, S.Kom.',
            'nip' => '198501012010011005',
            'jenis_kelamin' => 'L',
            'jenis_gtk' => 'guru',
            'status_kepegawaian' => 'gty',
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(Pengguna::class)
            ->call('create')
            ->set('profileType', 'pegawai')
            ->set('selectedPegawaiId', $pegawai->id)
            ->set('name', 'Budi Santoso, S.Kom.')
            ->set('username', '198501012010011005')
            ->set('email', 'budi@wikrama.sch.id')
            ->set('password', 'secret123')
            ->set('selectedRoles', ['Guru'])
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('username', '198501012010011005')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('Guru'));

        $pegawai->refresh();
        $this->assertEquals($user->id, $pegawai->user_id);
        $this->assertEquals('Pegawai', $user->linked_profile['label']);
    }

    public function test_reset_password_resets_to_default_and_enables_must_change_password(): void
    {
        $user = User::factory()->create([
            'username' => 'guru_test',
            'password' => Hash::make('oldpassword'),
            'must_change_password' => false,
        ]);

        Livewire::actingAs($this->admin)
            ->test(Pengguna::class)
            ->call('resetPassword', $user->id);

        $user->refresh();
        $this->assertTrue(Hash::check('wikrama123', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_delete_user_safely_unlinks_pegawai_and_protects_self(): void
    {
        $targetUser = User::factory()->create(['username' => 'guru_to_delete']);
        $pegawai = Pegawai::create([
            'user_id' => $targetUser->id,
            'nama_lengkap' => 'Guru Dihapus',
            'jenis_kelamin' => 'L',
            'jenis_gtk' => 'guru',
            'status_kepegawaian' => 'honor',
            'is_active' => true,
        ]);

        // Attempt deleting self -> should be blocked
        Livewire::actingAs($this->admin)
            ->test(Pengguna::class)
            ->call('deleteUser', $this->admin->id)
            ->assertSee('Anda tidak dapat menghapus akun Anda sendiri');

        $this->assertNotNull(User::find($this->admin->id));

        // Delete target user -> should succeed and unlink pegawai
        Livewire::actingAs($this->admin)
            ->test(Pengguna::class)
            ->call('deleteUser', $targetUser->id);

        $this->assertNull(User::find($targetUser->id));
        $pegawai->refresh();
        $this->assertNull($pegawai->user_id);
    }

    public function test_matriks_hak_akses_groups_and_toggle_group(): void
    {
        $registry = app(\App\Core\Modules\ModuleRegistry::class);
        $matrix = $registry->permissionMatrix();

        // Verify Master Akademik (akademik.tahun_ajaran) is under KURIKULUM group
        $this->assertArrayHasKey('akademik.tahun_ajaran', $matrix);
        $this->assertEquals('KURIKULUM', $matrix['akademik.tahun_ajaran']['group']);

        $component = Livewire::actingAs($this->admin)
            ->test(HakAkses::class)
            ->call('selectRole', (string) $this->guruRole->id)
            ->call('clearAllForRole');

        $this->assertEmpty($component->get('rolePermissions'));

        // Toggle all for KURIKULUM group
        $component->call('toggleAllForGroup', 'KURIKULUM');
        $kurikulumPerms = $component->get('rolePermissions');
        $this->assertNotEmpty($kurikulumPerms);

        // Check that an akademik permission is present
        $this->assertContains('akademik.tahun_ajaran.lihat', $kurikulumPerms);

        // Toggle off for KURIKULUM group
        $component->call('toggleAllForGroup', 'KURIKULUM');
        $this->assertEmpty($component->get('rolePermissions'));

        // Test search filter by group name
        $component->set('search', 'KURIKULUM');
        $component->assertSee('Master Akademik');
    }

    public function test_role_dengan_nol_ceklis_tidak_memiliki_menu_dan_ditolak_di_route_modul(): void
    {
        \App\Core\Support\PermissionSync::run();

        Livewire::actingAs($this->admin)
            ->test(HakAkses::class)
            ->call('selectRole', (string) $this->guruRole->id)
            ->call('clearAllForRole')
            ->call('save')
            ->assertHasNoErrors();

        $guruUser = User::factory()->create(['must_change_password' => false]);
        $guruUser->assignRole('Guru');

        $registry = app(\App\Core\Modules\ModuleRegistry::class);
        $this->assertSame([], $registry->menuFor($guruUser));

        $dashboardRes = $this->actingAs($guruUser)->get(route('dashboard'));
        $dashboardRes->assertOk();
        $dashboardRes->assertSee('Dashboard');
        $dashboardRes->assertDontSee('Panduan Aplikasi');
        $dashboardRes->assertDontSee('Buku Panduan SIRAGA');
        $dashboardRes->assertDontSee('KURIKULUM');
        $dashboardRes->assertDontSee('PENGATURAN');

        foreach ([
            '/panduan',
            '/sistem/hak-akses',
            '/akademik/jurusan',
            '/ai-assistant',
            '/ekskul',
            '/portal-siswa/beranda',
        ] as $url) {
            $this->actingAs($guruUser)->get($url)->assertForbidden();
        }
    }

    public function test_hak_akses_auto_dependency_crud_dengan_lihat_dan_independen_submenu(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(HakAkses::class)
            ->call('selectRole', (string) $this->guruRole->id)
            ->call('clearAllForRole');

        // 1. Mencentang aksi CRUD non-submenu otomatis mencentang lihat pada baris itu
        $component->call('togglePermission', 'akademik.jurusan.edit');
        $perms = $component->get('rolePermissions');
        $this->assertContains('akademik.jurusan.edit', $perms);
        $this->assertContains('akademik.jurusan.lihat', $perms);

        // 2. Melepas lihat otomatis melepas aksi CRUD non-submenu di baris yang sama
        $component->call('togglePermission', 'akademik.jurusan.lihat');
        $perms = $component->get('rolePermissions');
        $this->assertNotContains('akademik.jurusan.lihat', $perms);
        $this->assertNotContains('akademik.jurusan.edit', $perms);

        // 3. Mencentang submenu independen (keuangan.binaan) TIDAK otomatis mencentang keuangan.lihat
        $component->call('togglePermission', 'keuangan.binaan');
        $perms = $component->get('rolePermissions');
        $this->assertContains('keuangan.binaan', $perms);
        $this->assertNotContains('keuangan.lihat', $perms);

        // 4. Melepas keuangan.lihat TIDAK melepas keuangan.binaan
        $component->call('togglePermission', 'keuangan.lihat');
        $this->assertContains('keuangan.lihat', $component->get('rolePermissions'));
        $component->call('togglePermission', 'keuangan.lihat');
        $perms = $component->get('rolePermissions');
        $this->assertNotContains('keuangan.lihat', $perms);
        $this->assertContains('keuangan.binaan', $perms);
    }

    public function test_hak_akses_membersihkan_orphan_permission_saat_pilih_dan_simpan(): void
    {
        \App\Core\Support\PermissionSync::run();

        $orphan = \Spatie\Permission\Models\Permission::findOrCreate('legacy.orphan.permission', 'web');
        $this->guruRole->givePermissionTo(['akademik.jurusan.lihat', $orphan->name]);
        $this->assertTrue($this->guruRole->fresh()->hasPermissionTo($orphan->name));

        $component = Livewire::actingAs($this->admin)
            ->test(HakAkses::class)
            ->call('selectRole', (string) $this->guruRole->id);

        $selected = $component->get('rolePermissions');
        $this->assertContains('akademik.jurusan.lihat', $selected);
        $this->assertNotContains($orphan->name, $selected);

        $component->call('save')->assertHasNoErrors();

        $this->guruRole->refresh();
        $this->assertTrue($this->guruRole->hasPermissionTo('akademik.jurusan.lihat'));
        $this->assertFalse($this->guruRole->permissions->contains('name', $orphan->name));
    }

    public function test_seluruh_menu_modul_sinkron_satu_ke_satu_dengan_permission_matrix(): void
    {
        $registry = app(\App\Core\Modules\ModuleRegistry::class);
        $registry->clearCache();
        $allValidPerms = array_flip($registry->allPermissionNames());

        foreach ($registry->all() as $module) {
            $modulePermissions = $module['permissions'] ?? [];
            foreach ($module['menu'] ?? [] as $item) {
                $perm = $item['permission'] ?? '';
                $this->assertNotEmpty($perm, "Menu '{$item['label']}' pada modul '{$module['name']}' wajib memiliki permission.");
                $this->assertArrayHasKey($perm, $allValidPerms, "Permission '{$perm}' pada menu '{$item['label']}' tidak terdaftar di permissionMatrix().");

                $lastDot = strrpos($perm, '.');
                $resource = $lastDot !== false ? substr($perm, 0, $lastDot) : $perm;
                $action = $lastDot !== false ? substr($perm, $lastDot + 1) : '';
                $this->assertArrayHasKey($resource, $modulePermissions, "Menu '{$item['label']}' di modul '{$module['name']}' memakai permission modul lain ('{$perm}').");
                $this->assertContains($action, $modulePermissions[$resource]['actions'] ?? [], "Action '{$action}' untuk menu '{$item['label']}' tidak dideklarasikan di modul '{$module['name']}'.");
            }
        }
    }
}
