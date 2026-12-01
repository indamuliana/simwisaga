<?php

namespace App\Modules\Kepesantrenan\Livewire;

use App\Models\User;
use App\Modules\Kepesantrenan\Models\PesantrenSetoranHafalan;
use App\Modules\Kepesantrenan\Services\HafalanRankService;
use App\Modules\Kesiswaan\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class WidgetHafalanDashboard extends Component
{
    public static function canView(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->hasAnyRole(['Kepala Sekolah', 'Kesiswaan', 'Kurikulum', 'Operator', 'Tata Usaha', 'Guru'])) {
            return true;
        }

        if ($user->can('pesantren.rekap.lihat') || $user->can('pesantren.hafalan.lihat') || $user->can('pesantren.hafalan.input')) {
            return true;
        }

        if ($user->hasRole('Siswa')) {
            $siswa = Siswa::with('program:id,kode')
                ->where('user_id', $user->id)
                ->orWhere('nipd', $user->username)
                ->orWhere('nisn', $user->username)
                ->first(['id', 'program_id']);

            return $siswa?->program?->kode === 'UNG';
        }

        return false;
    }

    public function render(HafalanRankService $rankService)
    {
        $user = auth()->user();
        if (! self::canView($user)) {
            return '<div></div>';
        }

        $rekap = $rankService->getRekapLaporan();
        $leaderboard = $rankService->getLeaderboard(limit: 5);

        // Tren setoran 14 hari terakhir (SQLite & MySQL compatible)
        $end = Carbon::today();
        $start = $end->copy()->subDays(13);

        $setoranRaw = PesantrenSetoranHafalan::whereDate('tanggal', '>=', $start->toDateString())
            ->whereDate('tanggal', '<=', $end->toDateString())
            ->select(
                DB::raw('DATE(tanggal) as tgl'),
                DB::raw('COUNT(*) as jumlah_setoran'),
                DB::raw('COALESCE(SUM(total_ayat), 0) as total_ayat')
            )
            ->groupBy('tgl')
            ->get()
            ->keyBy(fn ($r) => Carbon::parse($r->tgl)->toDateString());

        $categories = [];
        $setoranSeries = [];
        $ayatSeries = [];
        $setoran7Hari = 0;
        $ayat7Hari = 0;
        $sevenDaysAgo = $end->copy()->subDays(6);

        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $dStr = $d->toDateString();
            $row = $setoranRaw->get($dStr);
            $cnt = (int) ($row->jumlah_setoran ?? 0);
            $ayat = (int) ($row->total_ayat ?? 0);

            $categories[] = $d->translatedFormat('d M');
            $setoranSeries[] = $cnt;
            $ayatSeries[] = $ayat;

            if ($d->gte($sevenDaysAgo)) {
                $setoran7Hari += $cnt;
                $ayat7Hari += $ayat;
            }
        }

        return view('kepesantrenan::livewire.widget-hafalan-dashboard', [
            'summary' => $rekap['summary'],
            'leaderboard' => $leaderboard,
            'setoran7Hari' => $setoran7Hari,
            'ayat7Hari' => $ayat7Hari,
            'trendChart' => [
                'categories' => $categories,
                'setoran' => $setoranSeries,
                'ayat' => $ayatSeries,
            ],
            'canOpenRekap' => $user !== null && ($user->isSuperAdmin() || $user->can('pesantren.rekap.lihat')),
        ]);
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div class="h-72 bg-surface-hover rounded-xl border border-border animate-pulse"></div>
        HTML;
    }
}
