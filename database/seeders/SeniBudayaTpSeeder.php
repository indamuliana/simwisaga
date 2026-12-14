<?php

namespace Database\Seeders;

use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\SeniBudaya\Services\SeniBudayaTpBankService;
use Illuminate\Database\Seeder;

class SeniBudayaTpSeeder extends Seeder
{
    public function run(): void
    {
        $ta = TahunAjaran::where('is_active', true)->first() ?? TahunAjaran::latest('id')->first();
        if (!$ta) {
            $this->command?->warn('Tidak ada Tahun Ajaran aktif untuk SeniBudayaTpSeeder.');
            return;
        }

        $result = app(SeniBudayaTpBankService::class)->syncForTahunAjaran($ta->id, null, true, false);

        $this->command?->info(
            "SeniBudayaTpSeeder ({$ta->nama}) selesai: "
            . "{$result['created']} TP dibuat, {$result['updated']} diperbarui, "
            . "{$result['unchanged']} sama, {$result['cleaned_dummy']} dummy dibersihkan."
        );
    }
}
