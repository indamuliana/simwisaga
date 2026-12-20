<?php

namespace App\Modules\Absensi\Livewire;

use App\Enums\StatusAbsensi;
use App\Modules\Absensi\Models\AbsensiHarian;
use App\Modules\Akademik\Support\AcademicContext;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class WidgetPeringatanAlpa extends Component
{
    public $siswaPeringatan = [];

    public function mount()
    {
        $user = auth()->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->canAny(['absensi.harian.lihat', 'absensi.rekap.lihat']))) {
            return;
        }

        $semester = AcademicContext::currentSemester();
        $semesterId = $semester?->id;

        if (! $semesterId) {
            return;
        }

        $results = AbsensiHarian::select('siswa_id', 'rombel_id', DB::raw('count(*) as total_alpa'))
            ->where('semester_id', $semesterId)
            ->where('status', StatusAbsensi::ALPA->value)
            ->groupBy('siswa_id', 'rombel_id')
            ->having('total_alpa', '>=', 3)
            ->with(['siswa:id,nama,nisn,nipd', 'rombel:id,nama'])
            ->orderBy('total_alpa', 'desc')
            ->limit(20)
            ->get();

        $this->siswaPeringatan = $results->map(function($row) {
            $spLevel = 'SP 1';
            $bgColor = 'bg-yellow-100 text-yellow-800';
            if ($row->total_alpa >= 9) {
                $spLevel = 'SP 3';
                $bgColor = 'bg-red-100 text-red-800';
            } elseif ($row->total_alpa >= 6) {
                $spLevel = 'SP 2';
                $bgColor = 'bg-orange-100 text-orange-800';
            }

            return [
                'nama' => $row->siswa?->nama ?? '-',
                'nis' => $row->siswa ? ($row->siswa->nipd ?: $row->siswa->nisn) : '-',
                'rombel' => $row->rombel?->nama ?? '-',
                'total_alpa' => $row->total_alpa,
                'sp_level' => $spLevel,
                'bg_color' => $bgColor,
            ];
        });
    }

    public function render()
    {
        return view('absensi::livewire.widget-peringatan-alpa');
    }
}
