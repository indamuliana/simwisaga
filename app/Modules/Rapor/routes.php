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

    $streamBulkPdf = function (string $view, array $viewData, string $filename, RaporScoreService $service, bool $isPhpEnabled = false) {
        @ini_set('memory_limit', '768M');
        @set_time_limit(180);
        $service->clearCache();
        gc_collect_cycles();

        $pdf = Pdf::loadView($view, $viewData)->setPaper('A4', 'portrait');
        if ($isPhpEnabled) {
            $pdf->setOption(['isPhpEnabled' => true]);
        }

        return $pdf->stream($filename);
    };

    // 2. Cetak Massal (Didefinisikan sebelum route berparameter {siswa_id})
    Route::get('/rapor/bulk/wikrama-nilai', function () use ($streamBulkPdf) {
        @ini_set('memory_limit', '768M');
        @set_time_limit(180);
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

        $filename = 'Rapor_Wikrama_Massal_' . ($scope === 'rayon' ? 'Rayon_' : 'Rombel_') . $targetId . '.pdf';
        return $streamBulkPdf('rapor::pdf.wikrama-nilai', compact('studentsData'), $filename, $service, true);
    })->name('rapor.cetak-massal.wikrama');

    $resolveCustomBulkStudents = function (bool $forPkl = false): array {
        @ini_set('memory_limit', '768M');
        @set_time_limit(180);
        $scope = request('scope', 'rombel');
        $targetId = request('target_id');
        $rombelIds = array_values(array_unique(array_filter(array_map('intval', (array) request('rombel_ids', [])))));
        $rayonIds = array_values(array_unique(array_filter(array_map('intval', (array) request('rayon_ids', [])))));
        $sortBy = request('sort_by', $scope === 'rayon' ? 'rayon' : 'rombel');
        $semesterId = request('semester_id');
        $tanggal = request('tanggal', date('Y-m-d'));

        if (empty($rombelIds) && empty($rayonIds) && $targetId) {
            if ($scope === 'rayon') {
                $rayonIds = [(int) $targetId];
            } else {
                $rombelIds = [(int) $targetId];
            }
        }

        $user = auth()->user();
        $authIds = array_filter([$user?->id, $user?->pegawai?->id]);
        $hasGlobalPrint = $user && ($user->isSuperAdmin() || $user->can('rapor.cetak') || ($forPkl && $user->can('pkl.cetak')));

        if (! $hasGlobalPrint) {
            $hasSelection = ! empty($rombelIds) || ! empty($rayonIds);
            $rombelsOk = empty($rombelIds) || (
                ! empty($authIds)
                && \App\Modules\Akademik\Models\Rombel::whereIn('id', $rombelIds)->whereIn('wali_kelas_id', $authIds)->count() === count($rombelIds)
            );
            $rayonsOk = empty($rayonIds) || (
                ! empty($authIds)
                && \App\Modules\Akademik\Models\Rayon::whereIn('id', $rayonIds)->whereIn('pembimbing_id', $authIds)->count() === count($rayonIds)
            );
            abort_unless($user && $hasSelection && $rombelsOk && $rayonsOk, 403, 'Anda tidak memiliki hak akses untuk mencetak massal kelompok ini.');
        }

        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();

        if (empty($rombelIds) && empty($rayonIds)) {
            return [$semester, $tanggal, $sortBy, $rombelIds, $rayonIds, collect()];
        }

        $query = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai', 'riwayatAkademiks'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));

        if (! empty($rombelIds)) {
            $query->inRombels($rombelIds);
        } elseif ($semester->tahun_ajaran_id) {
            $query->whereHas('rombel', fn ($rq) => $rq->where('tahun_ajaran_id', $semester->tahun_ajaran_id));
        }
        if (! empty($rayonIds)) {
            $query->whereIn('rayon_id', $rayonIds);
        }

        $siswas = $query->orderBy('nama')->get();
        $tingkatRank = ['X' => 1, 'XI' => 2, 'XII' => 3];
        $siswas = ($sortBy === 'rayon'
            ? $siswas->sortBy(fn ($s) => sprintf('%s|%s', strtolower((string) ($s->rayon?->nama ?? 'zzz')), strtolower((string) $s->nama)))
            : $siswas->sortBy(fn ($s) => sprintf(
                '%d|%s|%s',
                $tingkatRank[strtoupper((string) ($s->rombel?->tingkat ?? ''))] ?? 9,
                strtolower((string) ($s->rombel?->nama ?? 'zzz')),
                strtolower((string) $s->nama)
            ))
        )->values();

        return [$semester, $tanggal, $sortBy, $rombelIds, $rayonIds, $siswas];
    };

    Route::get('/rapor/bulk/pemerintah-nilai', function () use ($resolveCustomBulkStudents, $streamBulkPdf) {
        [$semester, $tanggal, $sortBy, $rombelIds, $rayonIds, $siswas] = $resolveCustomBulkStudents(false);
        $sekolah = School::current();
        $includePkl = request()->boolean('include_pkl');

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
                'pklPlacements' => $service->getPklPlacementsForSiswa($siswa->id, $semester->id),
            ];
        }

        $prefix = $includePkl ? 'Rapor_Pemerintah_PKL_' : 'Rapor_Pemerintah_';
        $filename = $prefix . ($sortBy === 'rayon' ? 'By_Rayon_' : 'By_Rombel_') . date('Ymd_His') . '.pdf';
        return $streamBulkPdf('rapor::pdf.pemerintah-nilai', compact('studentsData', 'includePkl'), $filename, $service, true);
    })->name('rapor.cetak-massal.pemerintah');

    Route::get('/rapor/bulk/pkl-nilai', function () use ($resolveCustomBulkStudents, $streamBulkPdf) {
        [$semester, $tanggal, $sortBy, $rombelIds, $rayonIds, $siswas] = $resolveCustomBulkStudents(true);
        $sekolah = School::current();

        if ($siswas->isEmpty()) {
            return back()->with('error', 'Tidak ada data siswa ditemukan untuk dicetak.');
        }

        $service = app(RaporScoreService::class);
        $service->clearCache();
        $service->preloadCohort($siswas, $semester, null, $tanggal);

        $isMultiOrRayon = request('scope') === 'rayon' || $sortBy === 'rayon' || ! empty($rayonIds) || count($rombelIds) > 1;
        $studentsData = [];
        foreach ($siswas as $siswa) {
            $placements = $service->getPklPlacementsForSiswa($siswa->id, $semester->id);
            if ($isMultiOrRayon && strtoupper((string) ($siswa->rombel?->tingkat ?? '')) !== 'XII' && $placements->isEmpty()) {
                continue;
            }
            $studentsData[] = [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'pklPlacements' => $placements,
            ];
        }

        if (empty($studentsData)) {
            return back()->with('error', 'Tidak ada siswa Kelas XII / peserta PKL pada kelompok ini.');
        }

        $filename = 'Rapor_PKL_' . ($sortBy === 'rayon' ? 'By_Rayon_' : 'By_Rombel_') . date('Ymd_His') . '.pdf';
        return $streamBulkPdf('rapor::pdf.pkl-nilai', compact('studentsData'), $filename, $service, false);
    })->name('rapor.cetak-massal.pkl');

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
                'pklPlacements' => $service->getPklPlacementsForSiswa($siswa->id, $semester->id),
            ]
        ];

        $includePkl = request()->boolean('include_pkl');
        $pdf = Pdf::loadView('rapor::pdf.pemerintah-nilai', compact('studentsData', 'includePkl'))
            ->setPaper('A4', 'portrait')
            ->setOption(['isPhpEnabled' => true]);

        $prefix = $includePkl ? 'Rapor_Pemerintah_PKL_Sem_' : 'Rapor_Pemerintah_Sem_';
        return $pdf->stream($prefix . $semester->semester . '_' . $siswa->nisn . '.pdf');
    };

    Route::get('/rapor/{siswa_id}/pemerintah-nilai', $renderPemerintahSingle)->whereNumber('siswa_id')->name('rapor.cetak.pemerintah');
    Route::get('/rapor/{siswa_id}/nilai', $renderPemerintahSingle)->whereNumber('siswa_id')->name('rapor.cetak.nilai');

    Route::get('/rapor/{siswa_id}/pkl-nilai', function ($siswa_id) {
        $siswa = Siswa::with(['rombel.jurusan', 'rombel.waliKelas', 'rayon.pembimbing.pegawai'])->findOrFail($siswa_id);
        abort_unless(auth()->user()->canViewStudent($siswa), 403, 'Anda tidak memiliki hak akses untuk melihat rapor PKL siswa ini.');

        $semesterId = request('semester_id');
        $semester = $semesterId ? Semester::findOrFail($semesterId) : Semester::where('is_active', true)->firstOrFail();
        $sekolah = School::current();
        $tanggal = request('tanggal', date('Y-m-d'));

        $service = app(RaporScoreService::class);
        $studentsData = [
            [
                'siswa' => $siswa,
                'semester' => $semester,
                'sekolah' => $sekolah,
                'tanggal' => $tanggal,
                'pklPlacements' => $service->getPklPlacementsForSiswa($siswa->id, $semester->id),
            ],
        ];

        $pdf = Pdf::loadView('rapor::pdf.pkl-nilai', compact('studentsData'))
            ->setPaper('A4', 'portrait');

        return $pdf->stream('Rapor_PKL_' . $siswa->nisn . '.pdf');
    })->whereNumber('siswa_id')->name('rapor.cetak.pkl');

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
