<?php

namespace App\Core\Livewire;

use App\Core\Livewire\ExecutiveSummaryWidget;
use App\Models\User;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Livewire\WidgetKontrakGtk;
use App\Modules\Kepesantrenan\Livewire\WidgetHafalanDashboard;
use App\Modules\Keuangan\Livewire\WidgetKeuanganDashboard;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render()
    {
        $user = auth()->user();
        $semester = AcademicContext::currentSemester();
        $tahunAjaran = AcademicContext::currentTahunAjaran();

        return view('livewire.dashboard', [
            'roles' => $user->getRoleNames(),
            'tahunAjaranNama' => $tahunAjaran?->nama ?? '-',
            'semesterNama' => $semester ? ucfirst($semester->semester) : '-',
            'quickActions' => $this->resolveQuickActions($user),
            'showPortalSiswaButton' => $user->hasRole('Siswa')
                && ($user->isSuperAdmin() || $user->can('portal_siswa.agenda.lihat'))
                && Route::has('portal-siswa.beranda'),
            'showExecutiveSummary' => ExecutiveSummaryWidget::canView($user),
            'showHafalanWidget' => WidgetHafalanDashboard::canView($user),
            'showKeuanganWidget' => WidgetKeuanganDashboard::canView($user),
            'showKontrakGtkWidget' => WidgetKontrakGtk::canView($user),
        ]);
    }

    protected function resolveQuickActions(User $user): array
    {
        $allow = fn (string $perm): bool => $user->isSuperAdmin() || $user->can($perm);

        $candidates = [
            [
                'show' => $user->hasRole('Siswa') && $allow('portal_siswa.agenda.lihat') && Route::has('portal-siswa.beranda'),
                'route' => 'portal-siswa.beranda',
                'title' => 'Portal Siswa',
                'subtitle' => 'Beranda & Profil',
                'color' => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400',
                'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
            ],
            [
                'show' => $user->hasRole('Siswa') && $allow('portal_siswa.kehadiran.lihat') && Route::has('portal-siswa.kehadiran'),
                'route' => 'portal-siswa.kehadiran',
                'title' => 'Kehadiran Saya',
                'subtitle' => 'Rekap Presensi',
                'color' => 'bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400',
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'show' => $user->hasRole('Siswa') && $allow('portal_siswa.nilai.lihat') && Route::has('portal-siswa.nilai-rapor'),
                'route' => 'portal-siswa.nilai-rapor',
                'title' => 'Nilai & Rapor',
                'subtitle' => 'Akademik Saya',
                'color' => 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400',
                'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
            [
                'show' => $allow('absensi.harian.lihat') && Route::has('absensi.dashboard'),
                'route' => 'absensi.dashboard',
                'title' => 'Dashboard Absensi',
                'subtitle' => 'Pantau Kehadiran',
                'color' => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400',
                'icon' => 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z',
            ],
            [
                'show' => $allow('absensi.harian.input') && Route::has('absensi.harian'),
                'route' => 'absensi.harian',
                'title' => 'Presensi Harian',
                'subtitle' => 'Input Kehadiran',
                'color' => 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400',
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'show' => $allow('penilaian.lihat') && Route::has('penilaian.index'),
                'route' => 'penilaian.index',
                'title' => 'Nilai Mapel',
                'subtitle' => 'Formatif & STS',
                'color' => 'bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400',
                'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
            ],
            [
                'show' => $allow('rapor.lihat') && Route::has('rapor.wikrama'),
                'route' => 'rapor.wikrama',
                'title' => 'Rapor Wikrama',
                'subtitle' => 'Cetak Rapor 9M',
                'color' => 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400',
                'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
            [
                'show' => $allow('pesantren.hafalan.input') && Route::has('pesantren.hafalan'),
                'route' => 'pesantren.hafalan',
                'title' => 'Input Hafalan',
                'subtitle' => 'Setoran Santri',
                'color' => 'bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400',
                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
            ],
            [
                'show' => $allow('keuangan.transaksi') && Route::has('keuangan.kasir'),
                'route' => 'keuangan.kasir',
                'title' => 'Kasir Keuangan',
                'subtitle' => 'Pembayaran Siswa',
                'color' => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400',
                'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
            ],
            [
                'show' => $allow('sarpras.pengajuan.lihat') && Route::has('sarpras.pengajuan'),
                'route' => 'sarpras.pengajuan',
                'title' => 'Pengajuan Sarpras',
                'subtitle' => 'Aset & Pengadaan',
                'color' => 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400',
                'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5',
            ],
            [
                'show' => $allow('panduan.rapor_wikrama.lihat') && Route::has('panduan.rapor-wikrama'),
                'route' => 'panduan.rapor-wikrama',
                'title' => 'Buku Panduan',
                'subtitle' => 'Panduan Rapor 9M',
                'color' => 'bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400',
                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
            ],
        ];

        return collect($candidates)
            ->filter(fn (array $item) => $item['show'])
            ->take(6)
            ->map(fn (array $item) => [
                'url' => route($item['route']),
                'title' => $item['title'],
                'subtitle' => $item['subtitle'],
                'color' => $item['color'],
                'icon' => $item['icon'],
            ])
            ->values()
            ->all();
    }
}
