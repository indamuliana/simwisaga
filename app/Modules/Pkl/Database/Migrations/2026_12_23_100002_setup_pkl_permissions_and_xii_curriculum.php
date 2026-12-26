<?php

use App\Core\Support\PermissionSync;
use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\StrukturKurikulum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            try {
                PermissionSync::run();
            } catch (\Throwable) {
                // Abaikan bila registry belum tercache di environment pengujian minimal
            }

            $allPerms = ['pkl.lihat', 'pkl.kelola', 'pkl.nilai', 'pkl.cetak'];
            foreach ($allPerms as $perm) {
                Permission::findOrCreate($perm, 'web');
            }

            $roleMap = [
                'Super Admin' => $allPerms,
                'Admin' => $allPerms,
                'Kurikulum' => $allPerms,
                'Operator' => $allPerms,
                'Kepala Sekolah' => ['pkl.lihat', 'pkl.cetak'],
                'Guru' => ['pkl.lihat', 'pkl.nilai', 'pkl.cetak'],
                'Wali Kelas' => ['pkl.lihat', 'pkl.nilai', 'pkl.cetak'],
                'Pembimbing Rayon' => ['pkl.lihat', 'pkl.nilai', 'pkl.cetak'],
            ];

            foreach ($roleMap as $roleName => $perms) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role) {
                    $role->givePermissionTo($perms);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        Cache::forget('siraga_modules_manifest');

        // Aktifkan mapel Kelas XII Semester 1 di struktur_kurikulums (idempoten & aman di DB test kosong)
        if (! Schema::hasTable('struktur_kurikulums') || ! Schema::hasTable('mapels') || ! Schema::hasTable('jurusans')) {
            return;
        }

        $taIds = DB::table('struktur_kurikulums')
            ->where('tingkat', 'XII')
            ->distinct()
            ->pluck('tahun_ajaran_id');

        if ($taIds->isEmpty() && Schema::hasTable('tahun_ajarans')) {
            $taIds = DB::table('tahun_ajarans')->where('is_active', true)->pluck('id');
        }

        if ($taIds->isEmpty()) {
            return;
        }

        $mapelsByKode = Mapel::whereIn('kode', ['PAIBP', 'PDPS', 'BIND', 'MATE', 'BING', 'KKPP', 'KKTJ', 'KKHT', 'KKPMN', 'KIK'])
            ->get()
            ->keyBy('kode');

        $kkByJurusan = [
            'PPLG' => 'KKPP',
            'TJKT' => 'KKTJ',
            'HTL' => 'KKHT',
            'PMN' => 'KKPMN',
        ];

        $jurusans = Jurusan::all();

        foreach ($taIds as $taId) {
            foreach ($jurusans as $jurusan) {
                $jurKode = strtoupper((string) $jurusan->kode);
                $items = [
                    'PAIBP' => [3, 3, 1],
                    'PDPS' => [2, 2, 2],
                    'BIND' => [2, 2, 3],
                    'MATE' => [3, 3, 4],
                    'BING' => [3, 3, 5],
                    'KIK' => [5, 5, 7],
                ];

                if (isset($kkByJurusan[$jurKode])) {
                    $items[$kkByJurusan[$jurKode]] = [22, 22, 6];
                }

                foreach ($items as $kode => [$jpGanjil, $jpGenap, $urutan]) {
                    $mapel = $mapelsByKode->get($kode);
                    if (! $mapel) {
                        continue;
                    }

                    StrukturKurikulum::updateOrCreate(
                        [
                            'tahun_ajaran_id' => $taId,
                            'jurusan_id' => $jurusan->id,
                            'tingkat' => 'XII',
                            'mapel_id' => $mapel->id,
                        ],
                        [
                            'jp_per_minggu' => $jpGanjil,
                            'jp_ganjil' => $jpGanjil,
                            'jp_genap' => $jpGenap,
                            'urutan' => $urutan,
                        ]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        // Biarkan hak akses dan struktur kurikulum tetap utuh saat rollback parsial
    }
};
