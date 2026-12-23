<?php

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\StrukturKurikulum;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use App\Modules\SeniBudaya\Services\SeniBudayaTpBankService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('seni_budayas') || ! Schema::hasTable('struktur_kurikulums')) {
            return;
        }

        // 1. Set bobot 0% presensi + 100% asesmen untuk 5 cabang Seni Budaya
        SeniBudaya::whereIn('kode', ['PADUS', 'MUSIK', 'RUPA', 'TARI', 'TEATER'])
            ->update([
                'bobot_presensi' => 0,
                'bobot_penilaian' => 100,
            ]);

        $ta = TahunAjaran::where('nama', '2026/2027')->first()
            ?? TahunAjaran::where('is_active', true)->first();

        if (! $ta) {
            return;
        }

        // 2. Aktifkan SENI di StrukturKurikulum tingkat XI agar tampil di Rapor Pemerintah
        $seni = Mapel::where('kode', 'SENI')->first();
        $jurusans = Jurusan::whereIn('kode', ['PPLG', 'TJKT', 'PMN', 'HTL'])->get();

        if ($seni && $jurusans->isNotEmpty()) {
            foreach ($jurusans as $jurusan) {
                StrukturKurikulum::updateOrCreate(
                    [
                        'tahun_ajaran_id' => $ta->id,
                        'jurusan_id' => $jurusan->id,
                        'tingkat' => 'XI',
                        'mapel_id' => $seni->id,
                    ],
                    [
                        'jp_per_minggu' => 2,
                        'jp_ganjil' => 2,
                        'jp_genap' => 2,
                        'urutan' => 6,
                    ]
                );
            }
        }

        // 3. Pastikan TP Semester 1 tersedia untuk cabang yang belum punya TP aktif sama sekali
        $sem1 = Semester::where('tahun_ajaran_id', $ta->id)->where('semester', 'ganjil')->first();
        if ($sem1 && Schema::hasTable('seni_budaya_tps')) {
            $bankService = app(SeniBudayaTpBankService::class);
            $cabangs = SeniBudaya::whereIn('kode', ['PADUS', 'MUSIK', 'RUPA', 'TARI', 'TEATER'])->get();
            foreach ($cabangs as $cabang) {
                $hasSem1Tp = SeniBudayaTp::where('seni_budaya_id', $cabang->id)
                    ->where('semester_id', $sem1->id)
                    ->where('is_active', true)
                    ->exists();
                if (! $hasSem1Tp) {
                    $bankService->syncForSemester($sem1, $cabang->id, false, false);
                }
            }
        }
    }

    public function down(): void
    {
        //
    }
};
