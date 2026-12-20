<?php

namespace App\Core\Livewire;

use App\Models\User;
use App\Modules\Absensi\Models\AbsensiHarian;
use App\Modules\Absensi\Services\DashboardAbsensiService;
use App\Modules\Akademik\Models\PenugasanMengajar;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\NilaiAkhir;
use Carbon\Carbon;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class ExecutiveSummaryWidget extends Component
{
    public string $chartRange = '7d';
    public string $tingkat = '';
    public string $rombelId = '';
    public string $rayonId = '';

    public function setChartRange(string $range): void
    {
        if (in_array($range, ['7d', '14d', '30d', 'bulan_ini'], true)) {
            $this->chartRange = $range;
        }
    }

    public function resetChartFilters(): void
    {
        $this->chartRange = '7d';
        $this->tingkat = '';
        $this->rombelId = '';
        $this->rayonId = '';
    }

    public static function canView(?User $user): bool
    {
        return $user !== null
            && ($user->isSuperAdmin() || $user->canAny([
                'dashboard_data.dashboard.lihat',
                'kesiswaan.siswa.lihat',
                'absensi.harian.lihat',
            ]));
    }

    public function render(DashboardAbsensiService $absensiService)
    {
        $user = auth()->user();
        if (! self::canView($user)) {
            return '<div></div>';
        }

        $semester = AcademicContext::currentSemester();
        $semesterId = $semester?->id;
        $tahunAjaran = AcademicContext::currentTahunAjaran();
        $tahunAjaranNama = $tahunAjaran?->nama ?? '-';
        $semesterNama = $semester ? ucfirst($semester->semester) : '-';

        // 1. Demografi Siswa & GTK
        $siswaLaki = Siswa::where('status', 'aktif')->where('jk', 'L')->count();
        $siswaPerempuan = Siswa::where('status', 'aktif')->where('jk', 'P')->count();
        $totalSiswa = $siswaLaki + $siswaPerempuan;

        $totalGuru = Pegawai::where('is_active', true)->where('jenis_gtk', 'like', '%Guru%')->count();
        $totalTendik = Pegawai::where('is_active', true)->where('jenis_gtk', 'not like', '%Guru%')->count();
        $totalGTK = $totalGuru + $totalTendik;

        if ($totalGTK === 0) {
            $totalGTK = Pegawai::where('is_active', true)->count();
            $totalGuru = $totalGTK;
        }

        // 2. Kehadiran Hari Ini (atau Hari Efektif Terakhir) + Grafik Interaktif + Progres Rombel
        $todayStr = Carbon::today()->toDateString();
        $hasToday = AbsensiHarian::where('tanggal', $todayStr)->exists();
        $latestRecorded = $hasToday ? $todayStr : AbsensiHarian::where('tanggal', '<=', $todayStr)->max('tanggal');
        $targetTanggal = $latestRecorded ? Carbon::parse($latestRecorded)->toDateString() : $todayStr;
        $tanggalLabel = $hasToday
            ? 'Hari ini ('.Carbon::today()->translatedFormat('d M Y').')'
            : ($latestRecorded ? Carbon::parse($latestRecorded)->translatedFormat('d M Y') : 'Belum Ada Presensi');

        $absensiData = $absensiService->buildDashboardData($user, [
            'tanggal' => $targetTanggal,
            'tingkat' => $this->tingkat,
            'rombel_id' => $this->rombelId,
            'rayon_id' => $this->rayonId,
            'chart_range' => $this->chartRange,
            'ignore_scope' => true,
        ]);

        // Progres kepatuhan input rombel khusus hari ini agar status pagi selalu akurat
        $todayCompliance = $hasToday
            ? $absensiData['progress_rombel']
            : $absensiService->buildDashboardData($user, [
                'tanggal' => $todayStr,
                'tingkat' => $this->tingkat,
                'rombel_id' => $this->rombelId,
                'rayon_id' => $this->rayonId,
                'chart_range' => '7d',
                'ignore_scope' => true,
            ])['progress_rombel'];

        $todayBelumSiswa = array_sum(array_column($todayCompliance['items'], 'belum_absen'));
        $rombelBelumTuntas = array_values(array_filter(
            $todayCompliance['items'],
            fn (array $item) => $item['belum_absen'] > 0
        ));

        $kpiAbsen = $absensiData['kpi'];
        $filterOptions = $absensiService->getFilterOptions($user, true);

        // 3. Kesiapan Rapor 9M
        $penugasans = PenugasanMengajar::with('rombel')
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->get();

        $totalPenugasan = $penugasans->count();
        $penugasanIdsWith9m = NilaiAkhir::whereIn('penugasan_mengajar_id', $penugasans->pluck('id'))
            ->whereNotNull('data_9m')
            ->distinct()
            ->pluck('penugasan_mengajar_id')
            ->flip();

        $totalTuntas = $penugasanIdsWith9m->count();
        $persenKesiapan9m = $totalPenugasan > 0 ? round(($totalTuntas / $totalPenugasan) * 100, 1) : 0;

        $rombelGroups = $penugasans->groupBy(fn ($p) => $p->rombel?->nama ?? 'Umum')
            ->map(function ($group, $rombelNama) use ($penugasanIdsWith9m) {
                $total = $group->count();
                $tuntas = $group->filter(fn ($p) => $penugasanIdsWith9m->has($p->id))->count();
                $persen = $total > 0 ? round(($tuntas / $total) * 100, 1) : 0;

                return [
                    'rombel' => $rombelNama,
                    'total' => $total,
                    'tuntas' => $tuntas,
                    'persen' => $persen,
                ];
            })
            ->sortBy('rombel')
            ->values();

        $chartRaporCategories = $rombelGroups->pluck('rombel')->toArray();
        $chartRaporSeries = $rombelGroups->pluck('persen')->toArray();
        $chartRaporDetails = $rombelGroups->map(fn ($r) => $r['tuntas'].'/'.$r['total'].' Mapel')->toArray();

        if (empty($chartRaporCategories)) {
            $chartRaporCategories = ['Semua Rombel'];
            $chartRaporSeries = [0];
            $chartRaporDetails = ['0/0 Mapel'];
        }

        $this->dispatch('executive-kehadiran-chart-updated', chart: $absensiData['chart']);

        return view('livewire.executive-summary-widget', [
            'tahunAjaranNama' => $tahunAjaranNama,
            'semesterNama' => $semesterNama,
            'demografi' => [
                'totalSiswa' => $totalSiswa,
                'siswaLaki' => $siswaLaki,
                'siswaPerempuan' => $siswaPerempuan,
                'totalGTK' => $totalGTK,
                'guru' => $totalGuru,
                'tendik' => $totalTendik,
            ],
            'kehadiranHariIni' => [
                'persen' => $kpiAbsen['persen_hadir'],
                'tanggalLabel' => $tanggalLabel,
                'isToday' => $hasToday,
                'hadir' => $kpiAbsen['hadir'],
                'dispen' => $kpiAbsen['dispen_total'],
                'sakit' => $kpiAbsen['sakit'],
                'izin' => $kpiAbsen['izin'],
                'alpa' => $kpiAbsen['alpa'],
                'total' => $kpiAbsen['sudah_absen'],
                'delta' => $kpiAbsen['delta_persen_hadir'],
                'prevDateLabel' => $kpiAbsen['prev_date_label'],
            ],
            'kehadiranTren' => $absensiData['chart'],
            'progresRombelHariIni' => [
                'summary' => $todayCompliance['summary'],
                'belum_siswa' => $todayBelumSiswa,
                'belum_list' => array_slice($rombelBelumTuntas, 0, 4),
            ],
            'filterOptions' => $filterOptions,
            'canOpenAbsensiDashboard' => $user !== null && ($user->isSuperAdmin() || $user->can('absensi.harian.lihat')),
            'rapor9m' => [
                'persen' => $persenKesiapan9m,
                'totalPenugasan' => $totalPenugasan,
                'totalTuntas' => $totalTuntas,
                'categories' => $chartRaporCategories,
                'series' => $chartRaporSeries,
                'details' => $chartRaporDetails,
            ],
        ]);
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div class="space-y-6 animate-pulse">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="h-28 bg-surface-hover rounded-xl border border-border"></div>
                <div class="h-28 bg-surface-hover rounded-xl border border-border"></div>
                <div class="h-28 bg-surface-hover rounded-xl border border-border"></div>
                <div class="h-28 bg-surface-hover rounded-xl border border-border"></div>
            </div>
            <div class="space-y-6">
                <div class="h-72 bg-surface-hover rounded-xl border border-border"></div>
                <div class="h-72 bg-surface-hover rounded-xl border border-border"></div>
            </div>
        </div>
        HTML;
    }
}
