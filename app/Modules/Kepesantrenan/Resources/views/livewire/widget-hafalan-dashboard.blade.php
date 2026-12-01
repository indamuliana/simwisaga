<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-3"
     x-data="{
         chart: null,
         initChart(data) {
             if (typeof ApexCharts === 'undefined' || !data) return;
             const el = document.getElementById('chart-hafalan-setoran');
             if (!el) return;
             if (this.chart) {
                 this.chart.destroy();
                 this.chart = null;
             }
             const isDark = document.documentElement.classList.contains('dark');
             const textColor = '#9ca3af';
             const gridColor = isDark ? 'rgba(75, 85, 99, 0.25)' : 'rgba(229, 231, 235, 0.8)';

             this.chart = new ApexCharts(el, {
                 chart: {
                     type: 'bar',
                     height: 165,
                     toolbar: { show: false },
                     fontFamily: 'inherit',
                     zoom: { enabled: false }
                 },
                 series: [
                     { name: 'Setoran', data: data.setoran || [] }
                 ],
                 plotOptions: {
                     bar: { borderRadius: 4, columnWidth: '55%' }
                 },
                 colors: ['#10b981'],
                 dataLabels: { enabled: false },
                 xaxis: {
                     categories: data.categories || [],
                     labels: { style: { colors: textColor, fontSize: '9px' } },
                     axisBorder: { show: false },
                     axisTicks: { show: false }
                 },
                 yaxis: {
                     min: 0,
                     forceNiceScale: true,
                     labels: { style: { colors: textColor, fontSize: '10px' } }
                 },
                 grid: { borderColor: gridColor, strokeDashArray: 3 },
                 tooltip: {
                     theme: isDark ? 'dark' : 'light',
                     y: {
                         formatter: (val, { dataPointIndex }) => val + ' setoran (' + ((data.ayat || [])[dataPointIndex] || 0) + ' ayat)'
                     }
                 }
             });
             this.chart.render();
         }
     }"
     x-init="$nextTick(() => initChart(@js($trendChart)))">

    {{-- Header Compact --}}
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            Informasi Hafalan Al-Qur'an
        </h3>
        @if($canOpenRekap)
            <a href="{{ route('pesantren.rekap') }}" class="text-[11px] font-semibold text-primary hover:underline whitespace-nowrap">
                Rekap &rarr;
            </a>
        @endif
    </div>

    {{-- 4 KPI Compact --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
        <div class="px-2.5 py-2 rounded-lg border border-border bg-surface-hover/30">
            <span class="text-[10px] text-text-secondary block">Santri UNG</span>
            <span class="text-sm font-extrabold text-text-main">{{ number_format($summary['total_santri']) }}</span>
        </div>
        <div class="px-2.5 py-2 rounded-lg border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/40 dark:bg-emerald-950/20">
            <span class="text-[10px] text-emerald-700 dark:text-emerald-300 block">Total / Rata Juz</span>
            <span class="text-sm font-extrabold text-emerald-700 dark:text-emerald-400">{{ $summary['total_juz'] }} <span class="text-[10px] font-medium">({{ $summary['rata_juz'] }})</span></span>
        </div>
        <div class="px-2.5 py-2 rounded-lg border border-purple-200 dark:border-purple-800/70 bg-purple-50/40 dark:bg-purple-950/20">
            <span class="text-[10px] text-purple-700 dark:text-purple-300 block">Target 3 Juz</span>
            <span class="text-sm font-extrabold text-purple-700 dark:text-purple-400">{{ $summary['santri_mythic'] }} <span class="text-[10px] font-medium">({{ $summary['persen_mythic'] }}%)</span></span>
        </div>
        <div class="px-2.5 py-2 rounded-lg border border-blue-200 dark:border-blue-800/70 bg-blue-50/40 dark:bg-blue-950/20">
            <span class="text-[10px] text-blue-700 dark:text-blue-300 block">Setoran 7H</span>
            <span class="text-sm font-extrabold text-blue-700 dark:text-blue-400">{{ number_format($setoran7Hari) }} <span class="text-[10px] font-medium">({{ number_format($ayat7Hari) }} ayt)</span></span>
        </div>
    </div>

    {{-- Grid: Grafik Pendek + Top 5 Compact --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-start">
        <div class="lg:col-span-7">
            <div class="text-[11px] font-semibold text-text-secondary mb-1">Tren Setoran (14 Hari)</div>
            <div wire:ignore>
                <div id="chart-hafalan-setoran" class="w-full"></div>
            </div>
        </div>

        <div class="lg:col-span-5 space-y-1.5">
            <div class="text-[11px] font-semibold text-text-secondary mb-1">Top 5 Leaderboard</div>
            @forelse($leaderboard as $item)
                <div class="px-2 py-1.5 rounded-lg border border-border bg-surface-hover/30 flex items-center justify-between gap-1.5">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-extrabold shrink-0 {{ $item->ranking === 1 ? 'bg-amber-400 text-amber-950' : ($item->ranking === 2 ? 'bg-slate-300 text-slate-900' : ($item->ranking === 3 ? 'bg-orange-300 text-orange-950' : 'bg-surface-hover text-text-secondary border border-border')) }}">
                            {{ $item->ranking }}
                        </span>
                        <div class="min-w-0">
                            <div class="text-[11px] font-bold text-text-main truncate">{{ $item->siswa->nama }}</div>
                            <div class="text-[10px] text-text-muted truncate">{{ $item->siswa->rombel?->nama ?? '-' }}</div>
                        </div>
                    </div>
                    <div class="text-right shrink-0 flex items-center gap-1.5">
                        <span class="text-[11px] font-extrabold text-emerald-600 dark:text-emerald-400">{{ number_format($item->juz, 1) }}J</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold" style="{{ $item->rank['badge_style'] }}">
                            {{ $item->rank['name'] }}
                        </span>
                    </div>
                </div>
            @empty
                <div class="py-4 text-center text-[11px] text-text-muted border border-dashed border-border rounded-lg">
                    Belum ada data hafalan.
                </div>
            @endforelse
        </div>
    </div>
</div>
