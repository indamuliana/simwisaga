<?php

use App\Modules\AnalitikSpmb\Livewire\AsalSmpIndex;
use App\Modules\AnalitikSpmb\Livewire\MasterSmpIndex;
use App\Modules\AnalitikSpmb\Livewire\PerbaikanSmpIndex;
use App\Modules\AnalitikSpmb\Livewire\WilayahIndex;
use Illuminate\Support\Facades\Route;

Route::prefix('analitik-spmb')->name('analitik-spmb.')->group(function () {
    Route::get('/asal-smp', AsalSmpIndex::class)->middleware('can:analitik_spmb.asal_smp.lihat')->name('asal-smp');
    Route::get('/perbaikan-smp', PerbaikanSmpIndex::class)->middleware('can:analitik_spmb.perbaikan_smp.lihat')->name('perbaikan-smp');
    Route::get('/master-smp', MasterSmpIndex::class)->middleware('can:analitik_spmb.master_smp.lihat')->name('master-smp');
    Route::get('/wilayah', WilayahIndex::class)->middleware('can:analitik_spmb.wilayah.lihat')->name('wilayah');
});
