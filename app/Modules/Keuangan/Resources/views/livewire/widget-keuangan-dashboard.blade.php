<div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2.5 h-full">
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border">
        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5 truncate">
            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
            Ringkasan Keuangan ({{ $bulanLabel }})
        </h3>
        <div class="flex items-center gap-2 text-[11px] shrink-0">
            @if($canOpenKasir)
                <a href="{{ route('keuangan.kasir') }}" class="font-semibold text-emerald-600 dark:text-emerald-400 hover:underline">Kasir</a>
            @endif
            @if($canOpenKeuangan)
                <a href="{{ route('keuangan.index') }}" class="font-semibold text-primary hover:underline">Detail &rarr;</a>
            @endif
        </div>
    </div>

    <div class="space-y-2">
        <div class="px-3 py-2 rounded-lg border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/40 dark:bg-emerald-950/20 flex items-center justify-between gap-2">
            <div>
                <span class="text-[10px] font-semibold text-emerald-700 dark:text-emerald-300 block">Penerimaan Bulan Ini</span>
                <span class="text-[10px] text-text-muted">{{ number_format($jumlahTransaksi) }} transaksi</span>
            </div>
            <span class="text-sm font-extrabold text-emerald-700 dark:text-emerald-400 whitespace-nowrap">
                Rp {{ number_format($penerimaanBulanIni, 0, ',', '.') }}
            </span>
        </div>

        <div class="px-3 py-2 rounded-lg border border-amber-200 dark:border-amber-800/70 bg-amber-50/40 dark:bg-amber-950/20 flex items-center justify-between gap-2">
            <div>
                <span class="text-[10px] font-semibold text-amber-700 dark:text-amber-300 block">Tagihan Belum Lunas</span>
                <span class="text-[10px] text-text-muted">{{ number_format($jumlahTagihanBelumLunas) }} tagihan aktif</span>
            </div>
            <span class="text-sm font-extrabold text-amber-700 dark:text-amber-400 whitespace-nowrap">
                Rp {{ number_format($totalTunggakan, 0, ',', '.') }}
            </span>
        </div>

        <div class="px-3 py-2 rounded-lg border border-border bg-surface-hover/30 flex items-center justify-between gap-2">
            <span class="text-[11px] font-semibold text-text-secondary">Verifikasi Pembayaran Online</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $verifikasiMenunggu > 0 ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' }}">
                {{ number_format($verifikasiMenunggu) }} menunggu
            </span>
        </div>
    </div>
</div>
