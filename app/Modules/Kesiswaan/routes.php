<?php

use App\Modules\Kesiswaan\Livewire\CetakAbsensi;
use App\Modules\Kesiswaan\Livewire\KelulusanIndex;
use App\Modules\Kesiswaan\Livewire\KenaikanKelasIndex;
use App\Modules\Kesiswaan\Livewire\PemetaanAlamatSiswa;
use App\Modules\Kesiswaan\Livewire\PlottingProgramMassal;
use App\Modules\Kesiswaan\Livewire\PlottingRayonMassal;
use App\Modules\Kesiswaan\Livewire\PlottingRombelMassal;
use App\Modules\Kesiswaan\Livewire\SiswaCreate;
use App\Modules\Kesiswaan\Livewire\SiswaCustomExport;
use App\Modules\Kesiswaan\Livewire\SiswaDetail;
use App\Modules\Kesiswaan\Livewire\SiswaEdit;
use App\Modules\Kesiswaan\Livewire\SiswaImport;
use App\Modules\Kesiswaan\Livewire\SiswaIndex;
use App\Modules\Kesiswaan\Livewire\VerifikasiPerbaikanData;
use Illuminate\Support\Facades\Route;

Route::prefix('kesiswaan')->name('kesiswaan.')->group(function () {
    Route::middleware('can:kesiswaan.siswa.lihat')->group(function () {
        Route::get('/siswa', SiswaIndex::class)->name('siswa');
        Route::get('/cetak-absensi', CetakAbsensi::class)->name('cetak-absensi');
        Route::get('/download-custom', SiswaCustomExport::class)->name('download-custom');
    });

    Route::middleware('can:kesiswaan.siswa.tambah')->group(function () {
        Route::get('/siswa/create', SiswaCreate::class)->name('siswa.create');
        Route::get('/import-dapodik', SiswaImport::class)->name('import');
    });

    Route::get('/siswa/{id}', SiswaDetail::class)->middleware('can:kesiswaan.siswa.lihat')->name('siswa.show');

    Route::middleware('can:kesiswaan.siswa.edit')->group(function () {
        Route::get('/siswa/{id}/edit', SiswaEdit::class)->name('siswa.edit');
        Route::get('/pemetaan-alamat', PemetaanAlamatSiswa::class)->name('pemetaan-alamat');
        Route::get('/plotting-rombel', PlottingRombelMassal::class)->name('plotting-rombel');
        Route::get('/kenaikan-kelas', KenaikanKelasIndex::class)->name('kenaikan-kelas');
        Route::get('/kelulusan', KelulusanIndex::class)->name('kelulusan');
        Route::get('/plotting-program', PlottingProgramMassal::class)->name('plotting-program');
        Route::get('/plotting-rayon', PlottingRayonMassal::class)->name('plotting-rayon');
        Route::get('/verifikasi-perbaikan', VerifikasiPerbaikanData::class)->name('verifikasi-perbaikan');
    });
});
