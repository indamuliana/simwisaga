<?php

namespace App\Modules\Kepegawaian\Livewire;

use App\Models\User;
use App\Modules\Kepegawaian\Models\Pegawai;
use Carbon\Carbon;
use Livewire\Component;

class WidgetKontrakGtk extends Component
{
    public static function canView(?User $user): bool
    {
        return $user !== null
            && ($user->isSuperAdmin() || $user->can('kepegawaian.pegawai.lihat'));
    }

    public function render()
    {
        $user = auth()->user();
        if (! self::canView($user)) {
            return '<div></div>';
        }

        $today = Carbon::today();
        $limitDate = $today->copy()->addDays(60);

        $pegawais = Pegawai::where('is_active', true)
            ->whereNotNull('habis_kontrak')
            ->whereDate('habis_kontrak', '<=', $limitDate->toDateString())
            ->orderBy('habis_kontrak')
            ->limit(8)
            ->get(['id', 'nama_lengkap', 'gelar_depan', 'gelar_belakang', 'jenis_gtk', 'habis_kontrak'])
            ->map(function (Pegawai $p) use ($today) {
                $sisaHari = (int) $today->diffInDays($p->habis_kontrak->copy()->startOfDay(), false);

                return [
                    'id' => $p->id,
                    'nama' => $p->nama_gelar,
                    'jenis' => $p->jenis_gtk ?: 'GTK',
                    'tanggal' => $p->habis_kontrak->translatedFormat('d M Y'),
                    'sisa_hari' => $sisaHari,
                    'url' => route('kepegawaian.pegawai.show', $p->id),
                ];
            });

        if ($pegawais->isEmpty()) {
            return '<div></div>';
        }

        return view('kepegawaian::livewire.widget-kontrak-gtk', [
            'pegawais' => $pegawais,
        ]);
    }
}
