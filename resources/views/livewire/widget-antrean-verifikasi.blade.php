@php
    $pendingQueues = array_values(array_filter($queues, fn ($q) => $q['count'] > 0));
@endphp
<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2">
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full {{ $totalPending > 0 ? 'bg-rose-500' : 'bg-emerald-500' }}"></span>
            Perlu Tindakan
        </h3>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $totalPending > 0 ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' }}">
            {{ $totalPending > 0 ? $totalPending . ' menunggu' : 'Semua beres' }}
        </span>
    </div>

    @if(! empty($pendingQueues))
        <div class="space-y-1.5">
            @foreach($pendingQueues as $q)
                <a href="{{ $q['route'] }}"
                   class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border border-border bg-surface-hover/30 hover:bg-surface-hover hover:border-primary/40 transition">
                    <span class="text-[11px] font-semibold text-text-main truncate">{{ $q['label'] }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                        {{ $q['count'] }}
                    </span>
                </a>
            @endforeach
        </div>
    @else
        <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium py-0.5">
            &check; Tidak ada antrean verifikasi yang menunggu.
        </div>
    @endif
</div>
