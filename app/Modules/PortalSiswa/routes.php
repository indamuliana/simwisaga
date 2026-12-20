<?php

use App\Modules\PortalSiswa\Livewire\BeasiswaSiswa;
use App\Modules\PortalSiswa\Livewire\BerandaSiswa;
use App\Modules\PortalSiswa\Livewire\KehadiranSiswa;
use App\Modules\PortalSiswa\Livewire\KepesantrenanSiswa;
use App\Modules\PortalSiswa\Livewire\KeuanganOrtu;
use App\Modules\PortalSiswa\Livewire\KontakSiswa;
use App\Modules\PortalSiswa\Livewire\NilaiRaporSiswa;
use App\Modules\PortalSiswa\Livewire\PrestasiSiswa;
use App\Modules\PortalSiswa\Livewire\ProfilSiswa;
use App\Modules\PortalSiswa\Livewire\SeniBudayaSiswa;
use App\Modules\PortalSiswa\Livewire\UpdSeniSiswa;
use App\Modules\PortalSiswa\Livewire\UpdSiswa;
use Illuminate\Support\Facades\Route;

Route::prefix('portal-siswa')->group(function () {
    Route::get('/beranda', BerandaSiswa::class)->middleware('can:portal_siswa.agenda.lihat')->name('portal-siswa.beranda');
    Route::get('/profil', ProfilSiswa::class)->middleware('can:portal_siswa.profil.lihat')->name('portal-siswa.profil');
    Route::get('/nilai-rapor', NilaiRaporSiswa::class)->middleware('can:portal_siswa.nilai.lihat')->name('portal-siswa.nilai-rapor');
    Route::get('/kehadiran', KehadiranSiswa::class)->middleware('can:portal_siswa.kehadiran.lihat')->name('portal-siswa.kehadiran');
    Route::get('/upd', UpdSiswa::class)->middleware('can:portal_siswa.upd.lihat')->name('portal-siswa.upd');
    Route::get('/seni-budaya', SeniBudayaSiswa::class)->middleware('can:portal_siswa.seni_budaya.lihat')->name('portal-siswa.seni-budaya');
    Route::get('/upd-seni', UpdSeniSiswa::class)->name('portal-siswa.upd-seni');
    Route::get('/prestasi', PrestasiSiswa::class)->middleware('can:portal_siswa.prestasi.lihat')->name('portal-siswa.prestasi');
    Route::get('/beasiswa', BeasiswaSiswa::class)->middleware('can:portal_siswa.beasiswa.lihat')->name('portal-siswa.beasiswa');
    Route::get('/kepesantrenan', KepesantrenanSiswa::class)->middleware('can:portal_siswa.kepesantrenan.lihat')->name('portal-siswa.kepesantrenan');
    Route::get('/kontak', KontakSiswa::class)->middleware('can:portal_siswa.kontak.lihat')->name('portal-siswa.kontak');
    Route::get('/keuangan', KeuanganOrtu::class)->middleware('can:portal_siswa.keuangan.lihat')->name('portal-siswa.keuangan');
});
