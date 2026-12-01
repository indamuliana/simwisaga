<div class="space-y-4"
     x-data="{
         chartKehadiran: null,
         chartRapor: null,
         renderKehadiran(chartData) {
             if (typeof ApexCharts === 'undefined' || !chartData) return;
             const el = document.getElementById('chart-kehadiran');
             if (!el) return;
             if (this.chartKehadiran) {
                 this.chartKehadiran.destroy();
                 this.chartKehadiran = null;
             }
             const isDark = document.documentElement.classList.contains('dark');
             const textColor = '#9ca3af';
             const gridColor = isDark ? 'rgba(75, 85, 99, 0.25)' : 'rgba(229, 231, 235, 0.8)';

             this.chartKehadiran = new ApexCharts(el, {
                 chart: {
                     type: 'area',
                     height: window.innerWidth < 640 ? 230 : 265,
                     toolbar: { show: false },
                     fontFamily: 'inherit',
                     zoom: { enabled: false }
                 },
                 series: [
                     { name: 'H (Hadir)', data: chartData.series?.H || [] },
                     { name: 'Dispen', data: chartData.series?.Dispen || [] },
                     { name: 'S (Sakit)', data: chartData.series?.S || [] },
                     { name: 'I (Izin)', data: chartData.series?.I || [] },
                     { name: 'A (Alpa)', data: chartData.series?.A || [] }
                 ],
                 xaxis: {
                     categories: chartData.categories || [],
                     labels: { style: { colors: textColor, fontSize: '11px' } },
                     axisBorder: { show: false },
                     axisTicks: { show: false }
                 },
                 yaxis: {
                     min: 0,
                     labels: { style: { colors: textColor, fontSize: '11px' } }
                 },
                 colors: ['#10b981', '#8b5cf6', '#f59e0b', '#3b82f6', '#ef4444'],
                 stroke: { curve: 'smooth', width: 2 },
                 fill: {
                     type: 'gradient',
                     gradient: { shadeIntensity: 1, opacityFrom: 0.3, opacityTo: 0.04, stops: [0, 95, 100] }
                 },
                 grid: { borderColor: gridColor, strokeDashArray: 3 },
                 legend: {
                     position: 'bottom',
                     horizontalAlign: 'center',
                     labels: { colors: textColor },
                     itemMargin: { horizontal: 8, vertical: 2 }
                 },
                 tooltip: {
                     theme: isDark ? 'dark' : 'light',
                     y: { formatter: (val) => val + ' siswa' }
                 }
             });
             this.chartKehadiran.render();
         },
         renderRapor(rapor) {
             if (typeof ApexCharts === 'undefined' || !rapor) return;
             const el = document.getElementById('chart-rapor-9m');
             if (!el) return;
             if (this.chartRapor) {
                 this.chartRapor.destroy();
                 this.chartRapor = null;
             }
             const isDark = document.documentElement.classList.contains('dark');
             const textColor = '#9ca3af';
             const gridColor = isDark ? 'rgba(75, 85, 99, 0.25)' : 'rgba(229, 231, 235, 0.8)';
             const details = rapor.details || [];

             this.chartRapor = new ApexCharts(el, {
                 chart: {
                     type: 'bar',
                     height: 175,
                     toolbar: { show: false },
                     fontFamily: 'inherit'
                 },
                 series: [{ name: 'Kesiapan Rapor 9M', data: rapor.series || [] }],
                 plotOptions: {
                     bar: { horizontal: true, borderRadius: 4, barHeight: '55%', dataLabels: { position: 'right' } }
                 },
                 colors: ['#4f46e5'],
                 dataLabels: {
                     enabled: true,
                     formatter: (val) => val + '%',
                     offsetX: 20,
                     style: { fontSize: '10px', fontWeight: 'bold', colors: [textColor] }
                 },
                 xaxis: {
                     categories: rapor.categories || [],
                     max: 100,
                     labels: { formatter: (val) => val + '%', style: { colors: textColor, fontSize: '10px' } },
                     axisBorder: { show: false },
                     axisTicks: { show: false }
                 },
                 yaxis: { labels: { style: { colors: textColor, fontSize: '11px', fontWeight: 600 } } },
                 grid: { borderColor: gridColor, strokeDashArray: 3 },
                 tooltip: {
                     theme: isDark ? 'dark' : 'light',
                     y: {
                         formatter: (val, { dataPointIndex }) => val + '% (' + (details[dataPointIndex] || '') + ')'
                     }
                 }
             });
             this.chartRapor.render();
         }
     }"
     x-init="$nextTick(() => { renderKehadiran(@js($kehadiranTren)); renderRapor(@js($rapor9m)); })"
     @executive-kehadiran-chart-updated.window="renderKehadiran($event.detail.chart)">

    <!-- 4 Kartu KPI Compact -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <!-- 1. Siswa Aktif -->
        <div class="card p-3 bg-surface border border-border rounded-xl shadow-xs">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-semibold text-text-secondary truncate">Siswa Aktif</span>
                <span class="w-2 h-2 rounded-full bg-blue-500 shrink-0"></span>
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-1">
                <span class="text-xl font-extrabold text-text-main tracking-tight">{{ number_format($demografi['totalSiswa']) }}</span>
                <span class="text-[10px] text-text-muted whitespace-nowrap">{{ $demografi['siswaLaki'] }}L &bull; {{ $demografi['siswaPerempuan'] }}P</span>
            </div>
        </div>

        <!-- 2. Kehadiran Siswa + Delta -->
        <div class="card p-3 bg-surface border border-border rounded-xl shadow-xs">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-semibold text-text-secondary truncate">Kehadiran</span>
                @if($kehadiranHariIni['delta'] !== null)
                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ $kehadiranHariIni['delta'] >= 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' }}"
                          title="Dibanding {{ $kehadiranHariIni['prevDateLabel'] }}">
                        {{ $kehadiranHariIni['delta'] >= 0 ? '+' : '' }}{{ number_format($kehadiranHariIni['delta'], 1) }}%
                    </span>
                @else
                    <span class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400">
                        {{ $kehadiranHariIni['isToday'] ? 'Hari Ini' : 'Efektif' }}
                    </span>
                @endif
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-1">
                <span class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight">{{ $kehadiranHariIni['persen'] }}%</span>
                <span class="text-[10px] text-text-muted truncate" title="{{ $kehadiranHariIni['tanggalLabel'] }}">
                    {{ $kehadiranHariIni['hadir'] }}H
                    @if($kehadiranHariIni['dispen'] > 0) {{ $kehadiranHariIni['dispen'] }}D @endif
                    @if($kehadiranHariIni['sakit'] > 0) <span class="text-amber-600">{{ $kehadiranHariIni['sakit'] }}S</span> @endif
                    @if($kehadiranHariIni['izin'] > 0) <span class="text-blue-600">{{ $kehadiranHariIni['izin'] }}I</span> @endif
                    @if($kehadiranHariIni['alpa'] > 0) <span class="text-rose-600 font-bold">{{ $kehadiranHariIni['alpa'] }}A</span> @endif
                </span>
            </div>
        </div>

        <!-- 3. Kesiapan Rapor 9M -->
        <div class="card p-3 bg-surface border border-border rounded-xl shadow-xs">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-semibold text-text-secondary truncate">Rapor 9M</span>
                <span class="w-2 h-2 rounded-full bg-indigo-500 shrink-0"></span>
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-1">
                <span class="text-xl font-extrabold text-indigo-600 dark:text-indigo-400 tracking-tight">{{ $rapor9m['persen'] }}%</span>
                <span class="text-[10px] text-text-muted whitespace-nowrap">{{ $rapor9m['totalTuntas'] }}/{{ $rapor9m['totalPenugasan'] }} Mapel</span>
            </div>
        </div>

        <!-- 4. GTK -->
        <div class="card p-3 bg-surface border border-border rounded-xl shadow-xs">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-[11px] font-semibold text-text-secondary truncate">Guru &amp; Tendik</span>
                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
            </div>
            <div class="mt-1 flex items-baseline justify-between gap-1">
                <span class="text-xl font-extrabold text-text-main tracking-tight">{{ number_format($demografi['totalGTK']) }}</span>
                <span class="text-[10px] text-text-muted whitespace-nowrap">{{ $demografi['guru'] }}G &bull; {{ $demografi['tendik'] }}T</span>
            </div>
        </div>
    </div>

    <!-- Grafik 1: Tren Kehadiran Siswa (DIPERTAHANKAN PENUH & LEGA) -->
    <div class="card p-4 sm:p-5 bg-surface border border-border rounded-xl shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-border">
            <div>
                <h3 class="text-sm sm:text-base font-bold text-text-main flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                    </svg>
                    Tren Kehadiran Siswa
                </h3>
                <p class="text-xs text-text-muted mt-0.5">
                    Periode: {{ $kehadiranTren['range_label'] ?: '-' }} &bull; Seri H, Dispen, S, I, A terpisah
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach(['7d' => '7H', '14d' => '14H', '30d' => '30H', 'bulan_ini' => 'Bulan Ini'] as $rKey => $rLabel)
                    <button type="button"
                            wire:click="setChartRange('{{ $rKey }}')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition border {{ $chartRange === $rKey ? 'bg-primary text-white border-primary' : 'bg-surface text-text-secondary border-border hover:bg-surface-hover' }}">
                        {{ $rLabel }}
                    </button>
                @endforeach
                @if($canOpenAbsensiDashboard)
                    <a href="{{ route('absensi.dashboard') }}"
                       class="px-2.5 py-1 rounded-lg text-[11px] font-semibold text-primary bg-primary-soft/50 hover:bg-primary-soft border border-primary/20 transition">
                        Dashboard Absensi &rarr;
                    </a>
                @endif
            </div>
        </div>

        <!-- Filter Bar Ringkas Grafik Kehadiran -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <select wire:model.live="tingkat" class="input text-xs py-1.5 w-full">
                <option value="">Semua Tingkat</option>
                @foreach($filterOptions['tingkats'] as $t)
                    <option value="{{ $t }}">Kelas {{ $t }}</option>
                @endforeach
            </select>

            <select wire:model.live="rombelId" class="input text-xs py-1.5 w-full">
                <option value="">{{ $filterOptions['has_full_access'] ? 'Semua Rombel' : 'Semua Rombel Binaan' }}</option>
                @foreach($filterOptions['rombels'] as $rombel)
                    <option value="{{ $rombel->id }}">{{ $rombel->nama }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-1.5">
                <select wire:model.live="rayonId" class="input text-xs py-1.5 w-full">
                    <option value="">{{ $filterOptions['has_full_access'] ? 'Semua Rayon' : 'Semua Rayon Binaan' }}</option>
                    @foreach($filterOptions['rayons'] as $rayon)
                        <option value="{{ $rayon->id }}">{{ $rayon->nama }}</option>
                    @endforeach
                </select>
                @if($tingkat || $rombelId || $rayonId || $chartRange !== '7d')
                    <button type="button" wire:click="resetChartFilters" class="btn btn-secondary text-[11px] px-2 py-1.5 shrink-0">
                        Reset
                    </button>
                @endif
            </div>
        </div>

        <div wire:ignore>
            <div id="chart-kehadiran" class="w-full min-h-[240px]"></div>
        </div>

        <!-- Ringkasan Kepatuhan Input Rombel Hari Ini -->
        <div class="pt-3 border-t border-border flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-semibold text-text-main">Kepatuhan Absensi Hari Ini:</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $progresRombelHariIni['belum_siswa'] === 0 && $progresRombelHariIni['summary']['total'] > 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' }}">
                    {{ $progresRombelHariIni['summary']['lengkap'] }}/{{ $progresRombelHariIni['summary']['total'] }} Rombel Tuntas
                </span>
                @if($progresRombelHariIni['belum_siswa'] > 0)
                    <span class="text-orange-600 dark:text-orange-400 font-medium">
                        &bull; {{ $progresRombelHariIni['belum_siswa'] }} siswa belum diabsen
                    </span>
                @endif
            </div>
            @if(! empty($progresRombelHariIni['belum_list']) && $canOpenAbsensiDashboard)
                <div class="flex items-center gap-1.5 flex-wrap">
                    @foreach($progresRombelHariIni['belum_list'] as $rBelum)
                        <a href="{{ $rBelum['input_url'] }}"
                           class="px-2 py-0.5 rounded text-[10px] font-semibold bg-orange-100 text-orange-700 dark:bg-orange-950/60 dark:text-orange-300 hover:underline"
                           title="{{ $rBelum['status_text'] }}">
                            {{ $rBelum['nama'] }} (-{{ $rBelum['belum_absen'] }})
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Grafik 2: Kesiapan Rapor 9 Minggu (Compact) -->
    <div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs">
        <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
            <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                Kesiapan Rapor 9 Minggu per Rombel
            </h3>
            <span class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/60 px-2 py-0.5 rounded-md border border-indigo-200 dark:border-indigo-900">
                Rata-rata {{ $rapor9m['persen'] }}%
            </span>
        </div>
        <div class="mt-2">
            <div id="chart-rapor-9m" class="w-full" wire:ignore></div>
        </div>
    </div>
</div>
