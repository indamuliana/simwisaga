<?php

use App\Modules\Kepesantrenan\Livewire\AbsenSholatIndex;
use App\Modules\Kepesantrenan\Livewire\HafalanInput;
use App\Modules\Kepesantrenan\Livewire\HalaqohIndex;
use App\Modules\Kepesantrenan\Livewire\KamarIndex;
use App\Modules\Kepesantrenan\Livewire\RekapHafalanIndex;
use Illuminate\Support\Facades\Route;

Route::prefix('kepesantrenan')->group(function () {
    Route::get('/kamar', KamarIndex::class)->middleware('can:pesantren.kamar.lihat')->name('pesantren.kamar');
    Route::get('/hafalan', HafalanInput::class)->middleware('can:pesantren.hafalan.input')->name('pesantren.hafalan');
    Route::get('/rekap', RekapHafalanIndex::class)->middleware('can:pesantren.rekap.lihat')->name('pesantren.rekap');
    Route::get('/halaqoh', HalaqohIndex::class)->middleware('can:pesantren.halaqoh.lihat')->name('pesantren.halaqoh');
    Route::get('/absen-sholat', AbsenSholatIndex::class)->middleware('can:pesantren.sholat.lihat')->name('pesantren.sholat');
});
