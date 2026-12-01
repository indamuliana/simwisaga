<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2.5">
    <div class="flex items-center justify-between pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
            <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            Agenda &amp; Libur Terdekat
        </h3>
        @auth
        @can('kalender.lihat')
        <a href="{{ route('kalender.index') }}" class="text-[11px] font-semibold text-primary hover:underline">
            Kalender &rarr;
        </a>
        @endcan
        @endauth
    </div>

    {{-- Info Hari Libur KBM Terdekat (Compact) --}}
    @if(isset($upcomingLiburs) && $upcomingLiburs->isNotEmpty())
        <div class="px-2.5 py-2 rounded-lg bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/70 space-y-1">
            <div class="text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-300">
                Hari Libur KBM Terdekat
            </div>
            @foreach($upcomingLiburs as $libur)
                <div class="flex items-center justify-between gap-2 text-[11px]">
                    <span class="font-semibold text-text-main truncate">{{ $libur->nama }}</span>
                    <span class="text-[10px] font-mono text-rose-700 dark:text-rose-300 whitespace-nowrap shrink-0">
                        {{ $libur->tgl_mulai->translatedFormat('d M') }}@if($libur->tgl_selesai && $libur->tgl_selesai->gt($libur->tgl_mulai)) &ndash; {{ $libur->tgl_selesai->translatedFormat('d M') }}@endif
                    </span>
                </div>
            @endforeach
        </div>
    @endif

    <div class="space-y-1.5 max-h-56 overflow-y-auto pr-0.5">
        @forelse($events as $event)
            <div class="flex items-center gap-2.5 px-2 py-1.5 rounded-lg border border-border bg-surface-hover/30 hover:bg-surface-hover/70 transition-colors">
                <div class="w-9 h-9 flex-shrink-0 rounded-lg flex flex-col items-center justify-center text-white" style="background-color: {{ $event->display_warna }}">
                    <span class="text-[9px] uppercase font-bold leading-none">{{ $event->tgl_mulai->translatedFormat('M') }}</span>
                    <span class="text-xs font-extrabold leading-none mt-0.5">{{ $event->tgl_mulai->format('d') }}</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="text-xs font-semibold text-text-main truncate">{{ $event->judul }}</div>
                    <div class="text-[10px] text-text-muted flex items-center gap-1.5 truncate mt-0.5">
                        <span class="font-semibold" style="color: {{ $event->display_warna }}">{{ $event->kategori?->nama ?? 'Kegiatan' }}</span>
                        <span>&bull;</span>
                        <span>
                            @if($event->is_all_day)
                                Seharian
                            @else
                                {{ substr($event->jam_mulai, 0, 5) }}&ndash;{{ substr($event->jam_selesai, 0, 5) }}
                            @endif
                        </span>
                        @if($event->lokasi)
                            <span>&bull;</span>
                            <span class="truncate">{{ $event->lokasi }}</span>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="py-4 text-center text-text-muted text-[11px]">
                Tidak ada agenda terdekat.
            </div>
        @endforelse
    </div>
</div>
