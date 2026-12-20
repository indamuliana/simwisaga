<?php

use App\Core\Modules\ModuleRegistry;
use App\Core\Support\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        PermissionSync::run();

        // Pastikan permission target sudah tersedia di DB sebelum migrasi role
        foreach ([
            'portal_siswa.keuangan.lihat',
            'portal_siswa.upd.lihat',
            'portal_siswa.seni_budaya.lihat',
            'portal_siswa.kontak.lihat',
            'portal_siswa.kepesantrenan.lihat',
        ] as $permName) {
            Permission::findOrCreate($permName, 'web');
        }

        Role::with('permissions')->chunkById(50, function ($roles) {
            foreach ($roles as $role) {
                if ($role->permissions->contains('name', 'keuangan.ortu')) {
                    $role->givePermissionTo('portal_siswa.keuangan.lihat');
                    $role->revokePermissionTo('keuangan.ortu');
                }

                if ($role->permissions->contains('name', 'portal_siswa.upd_seni.lihat')) {
                    $role->givePermissionTo([
                        'portal_siswa.upd.lihat',
                        'portal_siswa.seni_budaya.lihat',
                    ]);
                    $role->revokePermissionTo('portal_siswa.upd_seni.lihat');
                }

                if ($role->permissions->contains('name', 'portal_siswa.agenda.lihat')) {
                    $role->givePermissionTo([
                        'portal_siswa.kontak.lihat',
                        'portal_siswa.kepesantrenan.lihat',
                    ]);
                }
            }
        });

        // Hapus permission orphan yang tidak lagi terdaftar di ModuleRegistry
        $validPermissions = app(ModuleRegistry::class)->allPermissionNames();
        Permission::whereNotIn('name', $validPermissions)->get()->each(function (Permission $perm) {
            $perm->roles()->detach();
            $perm->users()->detach();
            $perm->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('siraga_modules_manifest');
    }

    public function down(): void
    {
        //
    }
};
