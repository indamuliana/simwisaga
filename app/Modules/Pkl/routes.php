<?php

use App\Modules\Akademik\Models\Semester;
use App\Modules\Pkl\Livewire\PklDudiMouIndex;
use App\Modules\Pkl\Livewire\PklMasterIndex;
use App\Modules\Pkl\Livewire\PklPenempatanIndex;
use App\Modules\Pkl\Livewire\PklPenilaianIndex;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Services\PklDudiMouExcelService;
use App\Modules\Pkl\Services\PklExcelService;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

Route::middleware('can:pkl.lihat')->prefix('pkl')->name('pkl.')->group(function () {
    Route::redirect('/', '/pkl/penempatan')->name('index');
    Route::get('/master', function () {
        if (request('activeTab') === 'dudi') {
            return new \Illuminate\Http\RedirectResponse(route('pkl.dudi-mou'));
        }

        return app(PklMasterIndex::class)();
    })->name('master');
    Route::get('/dudi-mou', PklDudiMouIndex::class)->name('dudi-mou');
    Route::get('/dudi-mou/export-excel', function () {
        $query = PklDudi::with('jurusans')->orderBy('nama');
        PklDudiMouIndex::applyFilters(
            $query,
            (string) request('search', ''),
            request('jurusan_id') ? (int) request('jurusan_id') : null,
            (string) request('ruang_lingkup', ''),
            (string) request('mou_status', '')
        );

        $spreadsheet = app(PklDudiMouExcelService::class)->buildExportSpreadsheet($query->get());
        $filename = 'Data_DUDI_MoU_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    })->name('dudi-mou.export-excel');
    Route::get('/dudi-mou/template-excel', function () {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses mengunduh template DUDI / MoU.');

        $spreadsheet = app(PklDudiMouExcelService::class)->buildTemplateSpreadsheet();
        $filename = 'Template_DUDI_MoU_' . date('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    })->name('dudi-mou.template-excel');
    Route::get('/penempatan', PklPenempatanIndex::class)->name('penempatan');
    Route::get('/penempatan/export-csv', function () {
        $semesterId = request('semester_id');
        $jurusanId = request('jurusan_id') ? (int) request('jurusan_id') : null;
        $search = (string) request('search', '');
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();

        $filename = 'Penempatan_PKL_Sem_' . $semester->semester . '_' . date('Ymd') . '.csv';

        return response()->streamDownload(function () use ($semester, $jurusanId, $search) {
            $out = fopen('php://output', 'w');
            app(PklExcelService::class)->writePlacementsCsv($out, $semester, $jurusanId, $search);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    })->name('penempatan.export-csv');
    Route::get('/penilaian', PklPenilaianIndex::class)->name('penilaian');

    Route::get('/template-excel', function () {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses untuk mengunduh template PKL.');

        $semesterId = request('semester_id');
        $rombelId = request('rombel_id') ? (int) request('rombel_id') : null;
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();

        $spreadsheet = app(PklExcelService::class)->buildTemplateSpreadsheet($semester, $rombelId);
        $filename = 'Template_PKL_' . ($rombelId ? "Rombel_{$rombelId}_" : 'Kelas_XII_') . date('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    })->name('template.download');
});
