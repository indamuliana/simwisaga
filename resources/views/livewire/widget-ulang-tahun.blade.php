<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2.5">
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
            <span aria-hidden="true">&#127874;</span>
            Ulang Tahun Pekan Ini
        </h3>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
            {{ $counts['semua'] }}
        </span>
    </div>

    {{-- Tab Filter Compact --}}
    <div class="grid grid-cols-3 gap-1 p-0.5 rounded-lg bg-surface-hover/70 border border-border text-[10px]">
        @foreach([
            'semua' => 'Semua (' . $counts['semua'] . ')',
            'gtk' => 'GTK (' . $counts['gtk'] . ')',
            'siswa' => 'Siswa (' . $counts['siswa'] . ')',
        ] as $tKey => $tLabel)
            <button type="button"
                    wire:click="setTab('{{ $tKey }}')"
                    class="py-1 px-1 rounded-md font-semibold transition truncate {{ $tab === $tKey ? 'bg-surface text-primary shadow-xs' : 'text-text-secondary hover:text-text-main' }}">
                {{ $tLabel }}
            </button>
        @endforeach
    </div>

    <div class="space-y-1.5 max-h-56 overflow-y-auto pr-0.5">
        @forelse($items as $item)
            <div class="px-2.5 py-1.5 rounded-lg border flex items-center justify-between gap-2 transition {{ $item['days_until'] === 0 ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800' : 'bg-surface-hover/30 border-border' }}">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <span class="px-1 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 {{ $item['type'] === 'gtk' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' : 'bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300' }}">
                            {{ $item['type_label'] }}
                        </span>
                        <span class="text-[11px] font-bold text-text-main truncate">{{ $item['nama'] }}</span>
                    </div>
                    <div class="text-[10px] text-text-muted truncate">
                        {{ $item['sub'] }} &bull; {{ $item['date_label'] }}
                    </div>
                </div>

                <div class="flex items-center gap-1 shrink-0">
                    @if($item['days_until'] === 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-200 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200">
                            Hari Ini
                        </span>
                    @elseif($item['days_until'] === 1)
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-semibold bg-surface text-text-secondary border border-border">
                            Besok
                        </span>
                    @else
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-semibold bg-surface text-text-muted border border-border">
                            {{ $item['days_until'] }} hr lagi
                        </span>
                    @endif

                    @if($canSendWa && $item['wa_url'])
                        <a href="{{ $item['wa_url'] }}"
                           target="_blank"
                           rel="noopener"
                           class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-600 text-white hover:opacity-90 transition"
                           title="Ucapkan selamat ulang tahun via WhatsApp">
                            WA
                        </a>
                    @endif
                </div>
            </div>
        @empty
            <div class="py-4 text-center text-[11px] text-text-muted">
                Tidak ada yang berulang tahun pekan ini.
            </div>
        @endforelse
    </div>
</div>
