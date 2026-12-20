<?php

use App\Modules\Akademik\Livewire\CustomKelompokIndex;
use App\Modules\Akademik\Livewire\JurusanIndex;
use App\Modules\Akademik\Livewire\MapelIndex;
use App\Modules\Akademik\Livewire\MapelPilihanIndex;
use App\Modules\Akademik\Livewire\PenugasanMengajarIndex;
use App\Modules\Akademik\Livewire\ProgramIndex;
use App\Modules\Akademik\Livewire\RayonIndex;
use App\Modules\Akademik\Livewire\RombelIndex;
use App\Modules\Akademik\Livewire\StrukturKurikulumIndex;
use App\Modules\Akademik\Livewire\TahunAjaranManager;
use Illuminate\Support\Facades\Route;

Route::prefix('akademik')->name('akademik.')->group(function () {
    Route::get('/tahun-ajaran', TahunAjaranManager::class)->middleware('can:akademik.tahun_ajaran.lihat')->name('tahun-ajaran');
    Route::get('/jurusan', JurusanIndex::class)->middleware('can:akademik.jurusan.lihat')->name('jurusan');
    Route::get('/rombel', RombelIndex::class)->middleware('can:akademik.rombel.lihat')->name('rombel');
    Route::get('/rayon', RayonIndex::class)->middleware('can:akademik.rayon.lihat')->name('rayon');
    Route::get('/program', ProgramIndex::class)->middleware('can:akademik.program.lihat')->name('program');
    Route::get('/mapel', MapelIndex::class)->middleware('can:akademik.mapel.lihat')->name('mapel');
    Route::get('/mapel-pilihan', MapelPilihanIndex::class)->middleware('can:akademik.mapil.lihat')->name('mapil');
    Route::get('/kurikulum', StrukturKurikulumIndex::class)->middleware('can:akademik.kurikulum.lihat')->name('kurikulum');
    Route::get('/penugasan', PenugasanMengajarIndex::class)->middleware('can:akademik.penugasan.lihat')->name('penugasan');
    Route::get('/custom-kelompok', CustomKelompokIndex::class)->middleware('can:akademik.custom_kelompok.lihat')->name('custom-kelompok');
});
