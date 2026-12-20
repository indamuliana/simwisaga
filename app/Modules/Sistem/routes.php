<?php

use App\Modules\Sistem\Livewire\DatabaseManager;
use App\Modules\Sistem\Livewire\HakAkses;
use App\Modules\Sistem\Livewire\IdentitasSekolah;
use App\Modules\Sistem\Livewire\LogAktivitas;
use App\Modules\Sistem\Livewire\Pengguna;
use Illuminate\Support\Facades\Route;

Route::prefix('sistem')->name('sistem.')->group(function () {
    Route::get('/sekolah', IdentitasSekolah::class)->middleware('can:sistem.sekolah.lihat')->name('sekolah');
    Route::get('/template-dokumen', \App\Modules\Sistem\Livewire\TemplateDokumenIndex::class)->middleware('can:sistem.template.lihat')->name('template');
    Route::get('/titimangsa-rapor', \App\Modules\Sistem\Livewire\PeriodeRaporIndex::class)->middleware('can:sistem.titimangsa.lihat')->name('titimangsa');
    Route::get('/database', DatabaseManager::class)->middleware('can:sistem.database.lihat')->name('database');
    Route::get('/pengguna', Pengguna::class)->middleware('can:sistem.pengguna.lihat')->name('pengguna');
    Route::get('/hak-akses', HakAkses::class)->middleware('can:sistem.hakakses.lihat')->name('hakakses');
    Route::get('/log-aktivitas', LogAktivitas::class)->middleware('can:sistem.audit.lihat')->name('audit');
});
