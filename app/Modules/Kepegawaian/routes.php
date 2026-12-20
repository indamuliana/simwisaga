<?php

use App\Modules\Kepegawaian\Livewire\PegawaiCreate;
use App\Modules\Kepegawaian\Livewire\PegawaiDetail;
use App\Modules\Kepegawaian\Livewire\PegawaiEdit;
use App\Modules\Kepegawaian\Livewire\PegawaiIndex;
use App\Modules\Kepegawaian\Livewire\PenugasanMengajarIndex;
use App\Modules\Kepegawaian\Livewire\StrukturOrganisasiIndex;
use Illuminate\Support\Facades\Route;

Route::prefix('kepegawaian')->name('kepegawaian.')->group(function () {
    Route::get('/pegawai', PegawaiIndex::class)->middleware('can:kepegawaian.pegawai.lihat')->name('pegawai');
    Route::get('/pegawai/create', PegawaiCreate::class)->middleware('can:kepegawaian.pegawai.tambah')->name('pegawai.create');
    Route::get('/pegawai/{id}', PegawaiDetail::class)->middleware('can:kepegawaian.pegawai.lihat')->name('pegawai.show');
    Route::get('/pegawai/{id}/edit', PegawaiEdit::class)->middleware('can:kepegawaian.pegawai.edit')->name('pegawai.edit');
    Route::get('/penugasan', fn () => redirect()->route('akademik.penugasan'))->middleware('can:akademik.penugasan.lihat')->name('penugasan');

    // Struktur Organisasi
    Route::get('/struktur-organisasi', StrukturOrganisasiIndex::class)->middleware('can:kepegawaian.struktur_organisasi.lihat')->name('struktur-organisasi');
});
