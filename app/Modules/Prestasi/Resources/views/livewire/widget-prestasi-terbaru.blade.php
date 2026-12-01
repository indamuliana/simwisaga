<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2.5 h-full">
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5 truncate">
            <span aria-hidden="true">&#127942;</span>
            Sorotan Prestasi Terbaru
        </h3>
        <a href="{{ $publicUrl }}" class="text-[11px] font-semibold text-primary hover:underline whitespace-nowrap">
            Semua &rarr;
        </a>
    </div>

    <div class="space-y-1.5 max-h-56 overflow-y-auto pr-0.5">
        @forelse($prestasis as $p)
            <div class="px-2.5 py-1.5 rounded-lg border border-border bg-surface-hover/30 flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ $p['tipe'] === 'Sekolah' ? 'bg-purple-100 text-purple-700 dark:bg-purple-950/60 dark:text-purple-300' : ($p['tipe'] === 'Guru' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300') }}">
                            {{ $p['tipe'] }}
                        </span>
                        <span class="text-[11px] font-bold text-text-main truncate">{{ $p['judul'] }}</span>
                    </div>
                    <div class="text-[10px] text-text-muted mt-0.5 truncate">
                        <span class="font-semibold text-amber-700 dark:text-amber-300">{{ $p['capaian'] }}</span> &bull; {{ $p['tingkat'] }} &bull; {{ $p['peraih'] }}
                    </div>
                </div>
                <span class="text-[10px] font-mono text-text-muted whitespace-nowrap shrink-0">
                    {{ $p['tanggal']?->translatedFormat('d M') ?? '-' }}
                </span>
            </div>
        @empty
            <div class="py-5 text-center text-xs text-text-muted">
                Belum ada data prestasi tercatat.
            </div>
        @endforelse
    </div>
</div>
