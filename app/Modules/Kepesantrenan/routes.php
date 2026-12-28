<?php

use App\Modules\Kepesantrenan\Livewire\AbsenSholatIndex;
use App\Modules\Kepesantrenan\Livewire\HafalanInput;
use App\Modules\Kepesantrenan\Livewire\HalaqohIndex;
use App\Modules\Kepesantrenan\Livewire\KamarIndex;
use App\Modules\Kepesantrenan\Livewire\RekapHafalanIndex;
use App\Modules\Kepesantrenan\Models\PesantrenHalaqoh;
use Illuminate\Support\Facades\Route;

Route::prefix('kepesantrenan')->group(function () {
    Route::get('/kamar', KamarIndex::class)->middleware('can:pesantren.kamar.lihat')->name('pesantren.kamar');
    Route::get('/hafalan', HafalanInput::class)->middleware('can:pesantren.hafalan.input')->name('pesantren.hafalan');
    Route::get('/rekap', RekapHafalanIndex::class)->middleware('can:pesantren.rekap.lihat')->name('pesantren.rekap');
    Route::get('/halaqoh', HalaqohIndex::class)->middleware('can:pesantren.halaqoh.lihat')->name('pesantren.halaqoh');
    Route::get('/halaqoh/export-csv', function () {
        $halaqohId = request('halaqoh_id') ? (int) request('halaqoh_id') : null;
        $halaqohs = PesantrenHalaqoh::with([
            'siswas' => fn ($q) => $q->with(['rombel', 'rayon', 'program'])->orderBy('nama'),
        ])
            ->when($halaqohId, fn ($q) => $q->where('id', $halaqohId))
            ->orderBy('nama_halaqoh')
            ->get();

        $filename = 'Data_Halaqoh_' . date('Ymd') . '.csv';

        return response()->streamDownload(function () use ($halaqohs) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['NIS', 'Nama', 'JK', 'Rombel', 'Rayon', 'Program', 'Halaqoh'], ',', '"', '');

            foreach ($halaqohs as $halaqoh) {
                foreach ($halaqoh->siswas as $siswa) {
                    fputcsv($out, [
                        $siswa->nipd ?? '',
                        $siswa->nama ?? '',
                        $siswa->jk ?? '',
                        $siswa->rombel?->nama ?? '',
                        $siswa->rayon?->nama ?? '',
                        $siswa->program?->nama ?? '',
                        $halaqoh->nama_halaqoh ?? '',
                    ], ',', '"', '');
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    })->middleware('can:pesantren.halaqoh.lihat')->name('pesantren.halaqoh.export-csv');
    Route::get('/absen-sholat', AbsenSholatIndex::class)->middleware('can:pesantren.sholat.lihat')->name('pesantren.sholat');
});
