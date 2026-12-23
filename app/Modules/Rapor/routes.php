<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Rapor\Livewire\RaporWikramaIndex;
use App\Modules\Rapor\Livewire\RaporPemerintahIndex;
use App\Modules\Rapor\Livewire\CatatanWaliKelasIndex;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Sistem\Models\School;
use App\Modules\Sistem\Models\PeriodeRapor;
use App\Modules\Rapor\Services\CatatanWaliKelasGeneratorService;
use App\Modules\Rapor\Services\RaporScoreService;
use Barryvdh\DomPDF\Facade\Pdf;

// 1. Menu Utama & Submodul Rapor
Route::middleware('can:rapor.lihat')->group(function () {
    Route::redirect('/rapor', '/rapor/wikrama')->name('rapor.index');
    Route::get('/rapor/wikrama', RaporWikramaIndex::class)->name('rapor.wikrama');
    Route::get('/rapor/pemerintah', RaporPemerintahIndex::class)->name('rapor.pemerintah');
    Route::get('/rapor/catatan-wali-kelas', CatatanWaliKelasIndex::class)->name('rapor.catatan-wali-kelas');
});

    // 2. Cetak Massal (Didefinisikan sebelum route berparameter {siswa_id})
    Route::get('/rapor/bulk/wikrama-nilai', function () {
        $scope = request('scope', 'rombel');
        $targetId = request('target_id');
        $periodeId = request('periode_id');
        $tanggal = request('tanggal', date('Y-m-d'));

        $user = auth()->user();
        $authIds = array_filter([$user?->id, $user?->pegawai?->id]);
        $isAuthorizedBulk = $user && ($user->isSuperAdmin() || $user->can('rapor.cetak') || (
            ($scope === 'rombel' && \App\Modules\Akademik\Models\Rombel::where('id', $targetId)->whereIn('wali_kelas_id', $authIds)->exists()) ||
            ($scope === 'rayon' && \App\Modules\Akademik\Models\Rayon::where('id', $targetId)->whereIn('pembimbing_id', $authIds)->exists())
        ));
        abort_unless($isAuthorizedBulk, 403, 'Anda tidak memiliki hak akses untuk mencetak massal rombel/rayon ini.');

        $semesterId = request('semester_id');
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();
        $sekolah = School::current();
        $periode = $periodeId ? PeriodeRapor::find($periodeId) : null;

        $query = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));
        if ($scope === 'rayon') {
            $query->where('rayon_id', $targetId);
        } else {
            $query->inRombel((int) $targetId);
        }
        $siswas = $query->orderBy('nama')->get();

        if ($siswas->isEmpty()) {
            return back()->with('error', 'Tidak ada data siswa ditemukan untuk dicetak.');
        }

        $service = app(RaporScoreService::class);
        $catatanGenerator = app(CatatanWaliKelasGeneratorService::class);
        $service->clearCache();
        $service->preloadCohort($siswas, $semester, $periode?->id);
        $targetKey = $service->resolveTargetPeriodKey($periode, $semester);
        $periodMeta = $service->getPeriodMeta($targetKey);

        $studentsData = [];
        foreach ($siswas as $siswa) {
            $records = $service->getWikramaAcademicRecords($siswa, $semester, $targetKey);
            $groupedAcademic = $service->groupAcademicRecords($records);
            $rekapAbsen = $service->getRekapAbsen($siswa->id, $semester->id, $periode);
            $ekskuls = $service->getEkskuls($siswa->id, $semester->id, $targetKey);
            $prestasis = $service->getPrestasiForSiswa($siswa->id, $semester->id, $periode?->id);
            $catatan = $catatanGenerator->resolveCatatan(
                $service->getCatatanForSiswa($siswa->id, $semester->id, $periode?->id),
                $siswa,
                $records,
                $rekapAbsen,
                $ekskuls,
                $prestasis,
                $semester,
                $periode,
            );

            $studentsData[] = [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'periode' => $periode,
                'periodMeta' => $periodMeta,
                'groupedAcademic' => $groupedAcademic,
                'catatan' => $catatan,
                'rekapAbsen' => $rekapAbsen,
                'ekskuls' => $ekskuls,
                'prestasis' => $prestasis,
            ];
        }

        $pdf = Pdf::loadView('rapor::pdf.wikrama-nilai', compact('studentsData'))
            ->setPaper('A4', 'portrait')
            ->setOption(['isPhpEnabled' => true]);

        $filename = 'Rapor_Wikrama_Massal_' . ($scope === 'rayon' ? 'Rayon_' : 'Rombel_') . $targetId . '.pdf';
        return $pdf->stream($filename);
    })->name('rapor.cetak-massal.wikrama');

    Route::get('/rapor/bulk/pemerintah-nilai', function () {
        $scope = request('scope', 'rombel');
        $targetId = request('target_id');
        $semesterId = request('semester_id');
        $tanggal = request('tanggal', date('Y-m-d'));

        $user = auth()->user();
        $authIds = array_filter([$user?->id, $user?->pegawai?->id]);
        $isAuthorizedBulk = $user && ($user->isSuperAdmin() || $user->can('rapor.cetak') || (
            ($scope === 'rombel' && \App\Modules\Akademik\Models\Rombel::where('id', $targetId)->whereIn('wali_kelas_id', $authIds)->exists()) ||
            ($scope === 'rayon' && \App\Modules\Akademik\Models\Rayon::where('id', $targetId)->whereIn('pembimbing_id', $authIds)->exists())
        ));
        abort_unless($isAuthorizedBulk, 403, 'Anda tidak memiliki hak akses untuk mencetak massal rombel/rayon ini.');

        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();
        $sekolah = School::current();

        $query = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai', 'riwayatAkademiks'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));
        if ($scope === 'rayon') {
            $query->where('rayon_id', $targetId);
        } else {
            $query->inRombel((int) $targetId);
        }
        $siswas = $query->orderBy('nama')->get();

        if ($siswas->isEmpty()) {
            return back()->with('error', 'Tidak ada data siswa ditemukan untuk dicetak.');
        }

        $service = app(RaporScoreService::class);
        $catatanGenerator = app(CatatanWaliKelasGeneratorService::class);
        $service->clearCache();
        $service->preloadCohort($siswas, $semester, null, $tanggal);
        $studentsData = [];

        foreach ($siswas as $siswa) {
            $records = $service->getPemerintahAcademicRecords($siswa, $semester);
            $groupedAcademic = $service->groupAcademicRecords($records);
            $rekapAbsen = $service->getRekapAbsen($siswa->id, $semester->id, null, $tanggal);
            $ekskuls = $service->getEkskuls($siswa->id, $semester->id, $semester->semester === 'genap' ? 'SAT' : 'SAS');
            $prestasis = $service->getPrestasiForSiswa($siswa->id, $semester->id, null);
            $catatan = $catatanGenerator->resolveCatatan(
                $service->getCatatanForSiswa($siswa->id, $semester->id, null),
                $siswa,
                $records,
                $rekapAbsen,
                $ekskuls,
                $prestasis,
                $semester,
                null,
            );

            $studentsData[] = [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'groupedAcademic' => $groupedAcademic,
                'catatan' => $catatan,
                'rekapAbsen' => $rekapAbsen,
                'ekskuls' => $ekskuls,
                'prestasis' => $prestasis,
            ];
        }

        $pdf = Pdf::loadView('rapor::pdf.pemerintah-nilai', compact('studentsData'))
            ->setPaper('A4', 'portrait')
            ->setOption(['isPhpEnabled' => true]);

        $filename = 'Rapor_Pemerintah_Massal_' . ($scope === 'rayon' ? 'Rayon_' : 'Rombel_') . $targetId . '.pdf';
        return $pdf->stream($filename);
    })->name('rapor.cetak-massal.pemerintah');

    // 3. Cetak Dokumen Rapor Wikrama Individual
    Route::get('/rapor/{siswa_id}/wikrama-nilai', function ($siswa_id) {
        $siswa = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai'])->findOrFail($siswa_id);
        abort_unless(auth()->user()->canViewStudent($siswa), 403, 'Anda tidak memiliki hak akses untuk melihat rapor siswa ini.');

        $semesterId = request('semester_id');
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();
        $sekolah = School::current();
        $tanggal = request('tanggal', date('Y-m-d'));
        $periodeId = request('periode_id');
        $periode = $periodeId ? PeriodeRapor::find($periodeId) : null;

        $service = app(RaporScoreService::class);
        $catatanGenerator = app(CatatanWaliKelasGeneratorService::class);
        $targetKey = $service->resolveTargetPeriodKey($periode, $semester);
        $periodMeta = $service->getPeriodMeta($targetKey);

        $records = $service->getWikramaAcademicRecords($siswa, $semester, $targetKey);
        $groupedAcademic = $service->groupAcademicRecords($records);
        $rekapAbsen = $service->getRekapAbsen($siswa->id, $semester->id, $periode);
        $ekskuls = $service->getEkskuls($siswa->id, $semester->id, $targetKey);
        $prestasis = $service->getPrestasiForSiswa($siswa->id, $semester->id, $periode?->id);
        $catatan = $catatanGenerator->resolveCatatan(
            $service->getCatatanForSiswa($siswa->id, $semester->id, $periode?->id),
            $siswa,
            $records,
            $rekapAbsen,
            $ekskuls,
            $prestasis,
            $semester,
            $periode,
        );

        $studentsData = [
            [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'periode' => $periode,
                'periodMeta' => $periodMeta,
                'groupedAcademic' => $groupedAcademic,
                'catatan' => $catatan,
                'rekapAbsen' => $rekapAbsen,
                'ekskuls' => $ekskuls,
                'prestasis' => $prestasis,
            ]
        ];

        $pdf = Pdf::loadView('rapor::pdf.wikrama-nilai', compact('studentsData'))
            ->setPaper('A4', 'portrait')
            ->setOption(['isPhpEnabled' => true]);

        return $pdf->stream('Rapor_Wikrama_' . ($periodMeta['period_key'] ?? '9M') . '_' . $siswa->nisn . '.pdf');
    })->whereNumber('siswa_id')->name('rapor.cetak.wikrama');

    // 4. Cetak Dokumen Rapor Pemerintah Individual
    $renderPemerintahSingle = function ($siswa_id) {
        $siswa = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai', 'riwayatAkademiks'])->findOrFail($siswa_id);
        abort_unless(auth()->user()->canViewStudent($siswa), 403, 'Anda tidak memiliki hak akses untuk melihat rapor siswa ini.');

        $semesterId = request('semester_id');
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();
        $sekolah = School::current();
        $tanggal = request('tanggal', date('Y-m-d'));

        $service = app(RaporScoreService::class);
        $catatanGenerator = app(CatatanWaliKelasGeneratorService::class);
        $records = $service->getPemerintahAcademicRecords($siswa, $semester);
        $groupedAcademic = $service->groupAcademicRecords($records);
        $rekapAbsen = $service->getRekapAbsen($siswa->id, $semester->id, null, $tanggal);
        $ekskuls = $service->getEkskuls($siswa->id, $semester->id, $semester->semester === 'genap' ? 'SAT' : 'SAS');
        $prestasis = $service->getPrestasiForSiswa($siswa->id, $semester->id, null);
        $catatan = $catatanGenerator->resolveCatatan(
            $service->getCatatanForSiswa($siswa->id, $semester->id, null),
            $siswa,
            $records,
            $rekapAbsen,
            $ekskuls,
            $prestasis,
            $semester,
            null,
        );

        $studentsData = [
            [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'groupedAcademic' => $groupedAcademic,
                'catatan' => $catatan,
                'rekapAbsen' => $rekapAbsen,
                'ekskuls' => $ekskuls,
                'prestasis' => $prestasis,
            ]
        ];

        $pdf = Pdf::loadView('rapor::pdf.pemerintah-nilai', compact('studentsData'))
            ->setPaper('A4', 'portrait')
            ->setOption(['isPhpEnabled' => true]);

        return $pdf->stream('Rapor_Pemerintah_Sem_' . $semester->semester . '_' . $siswa->nisn . '.pdf');
    };

    Route::get('/rapor/{siswa_id}/pemerintah-nilai', $renderPemerintahSingle)->whereNumber('siswa_id')->name('rapor.cetak.pemerintah');
    Route::get('/rapor/{siswa_id}/nilai', $renderPemerintahSingle)->whereNumber('siswa_id')->name('rapor.cetak.nilai');

    // 5. Dokumen Cover & Identitas Individual
    Route::get('/rapor/{siswa_id}/cover', function ($siswa_id) {
        $siswa = Siswa::with('rombel.jurusan')->findOrFail($siswa_id);
        abort_unless(auth()->user()->canViewStudent($siswa), 403, 'Anda tidak memiliki hak akses untuk melihat dokumen siswa ini.');
        $sekolah = School::current();

        $pdf = Pdf::loadView('rapor::pdf.cover', compact('siswa', 'sekolah'))->setPaper('A4', 'portrait');
        return $pdf->stream('Rapor_Cover_' . $siswa->nisn . '.pdf');
    })->whereNumber('siswa_id')->name('rapor.cetak.cover');

    Route::get('/rapor/{siswa_id}/identitas', function ($siswa_id) {
        $siswa = Siswa::findOrFail($siswa_id);
        abort_unless(auth()->user()->canViewStudent($siswa), 403, 'Anda tidak memiliki hak akses untuk melihat identitas siswa ini.');

        $pdf = Pdf::loadView('rapor::pdf.identitas', compact('siswa'))->setPaper('A4', 'portrait');
        return $pdf->stream('Rapor_Identitas_' . $siswa->nisn . '.pdf');
    })->whereNumber('siswa_id')->name('rapor.cetak.identitas');
