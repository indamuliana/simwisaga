<?php

namespace App\Modules\Keuangan\Livewire;

use App\Models\User;
use App\Modules\Keuangan\Models\PembayaranOnline;
use App\Modules\Keuangan\Models\Tagihan;
use App\Modules\Keuangan\Models\Transaksi;
use Carbon\Carbon;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class WidgetKeuanganDashboard extends Component
{
    public static function canView(?User $user): bool
    {
        return $user !== null
            && ($user->isSuperAdmin() || $user->canAny([
                'keuangan.lihat',
                'keuangan.transaksi',
                'keuangan.laporan',
            ]));
    }

    public function render()
    {
        $user = auth()->user();
        if (! self::canView($user)) {
            return '<div></div>';
        }

        $startOfMonth = Carbon::now()->startOfMonth();
        $endOfMonth = Carbon::now()->endOfMonth();

        $bulanQuery = Transaksi::whereBetween('tanggal_bayar', [$startOfMonth, $endOfMonth]);
        $penerimaanBulanIni = (float) (clone $bulanQuery)->sum('total_bayar');
        $jumlahTransaksi = (clone $bulanQuery)->count();

        $tagihanQuery = Tagihan::whereIn('status', ['belum_bayar', 'dicicil'])->where('sisa_tagihan', '>', 0);
        $totalTunggakan = (float) (clone $tagihanQuery)->sum('sisa_tagihan');
        $jumlahTagihanBelumLunas = (clone $tagihanQuery)->count();

        $verifikasiMenunggu = PembayaranOnline::where('status', 'menunggu')->count();

        return view('keuangan::livewire.widget-keuangan-dashboard', [
            'bulanLabel' => Carbon::now()->translatedFormat('F Y'),
            'penerimaanBulanIni' => $penerimaanBulanIni,
            'jumlahTransaksi' => $jumlahTransaksi,
            'totalTunggakan' => $totalTunggakan,
            'jumlahTagihanBelumLunas' => $jumlahTagihanBelumLunas,
            'verifikasiMenunggu' => $verifikasiMenunggu,
            'canOpenKasir' => $user->isSuperAdmin() || $user->can('keuangan.transaksi'),
            'canOpenKeuangan' => $user->isSuperAdmin() || $user->can('keuangan.lihat'),
        ]);
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div class="h-40 bg-surface-hover rounded-xl border border-border animate-pulse"></div>
        HTML;
    }
}
