<?php

namespace App\Modules\KalenderPendidikan\Livewire;

use App\Modules\KalenderPendidikan\Models\KalenderAgenda;
use App\Modules\KalenderPendidikan\Models\KalenderLibur;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class WidgetUpcomingEvents extends Component
{
    public int $limit = 5;
    public bool $isPublic = false;

    public function render()
    {
        $user = Auth::user();
        $todayStr = now()->toDateString();

        $query = KalenderAgenda::with('kategori')
            ->where('tgl_selesai', '>=', $todayStr)
            ->orderBy('tgl_mulai')
            ->orderBy('jam_mulai');

        if ($this->isPublic || ! $user) {
            $query->where('status', KalenderAgenda::STATUS_PUBLIK);
        } else {
            $query->visibleForUser($user);
        }

        $events = $query->take($this->limit)->get();

        $upcomingLiburs = KalenderLibur::where('is_kbm_libur', true)
            ->where('tgl_selesai', '>=', $todayStr)
            ->orderBy('tgl_mulai')
            ->limit(3)
            ->get();

        return view('kalenderpendidikan::livewire.widget-upcoming-events', [
            'events' => $events,
            'upcomingLiburs' => $upcomingLiburs,
        ]);
    }
}
