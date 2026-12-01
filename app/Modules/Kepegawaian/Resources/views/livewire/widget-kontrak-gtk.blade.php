<div class="card p-3.5 bg-surface border border-amber-300 dark:border-amber-800 rounded-xl shadow-xs space-y-2">
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
            Kontrak GTK (&le; 60 Hari)
        </h3>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
            {{ $pegawais->count() }}
        </span>
    </div>

    <div class="space-y-1.5 max-h-48 overflow-y-auto pr-0.5">
        @foreach($pegawais as $p)
            <a href="{{ $p['url'] }}"
               class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border border-border bg-surface-hover/30 hover:bg-surface-hover hover:border-amber-400 transition">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-text-main truncate">{{ $p['nama'] }}</div>
                    <div class="text-[10px] text-text-muted truncate">{{ $p['jenis'] }} &bull; {{ $p['tanggal'] }}</div>
                </div>
                <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold shrink-0 {{ $p['sisa_hari'] <= 0 ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : ($p['sisa_hari'] <= 14 ? 'bg-orange-100 text-orange-700 dark:bg-orange-950/60 dark:text-orange-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300') }}">
                    {{ $p['sisa_hari'] < 0 ? 'Lewat ' . abs($p['sisa_hari']) . ' hr' : ($p['sisa_hari'] === 0 ? 'Hari ini' : $p['sisa_hari'] . ' hr lagi') }}
                </span>
            </a>
        @endforeach
    </div>
</div>
