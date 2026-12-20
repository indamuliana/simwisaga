<?php

use App\Modules\Panduan\Livewire\PanduanIndex;
use App\Modules\Panduan\Livewire\PanduanRaporWikrama;
use Illuminate\Support\Facades\Route;

Route::prefix('panduan')->name('panduan.')->group(function () {
    Route::get('/', PanduanIndex::class)->middleware('can:panduan.siraga.lihat')->name('index');
    Route::get('/rapor-wikrama', PanduanRaporWikrama::class)->middleware('can:panduan.rapor_wikrama.lihat')->name('rapor-wikrama');
});
