<?php

namespace App\Modules\Prestasi\Livewire;

use App\Modules\Prestasi\Models\Prestasi;
use App\Modules\Prestasi\Models\PrestasiGuru;
use App\Modules\Prestasi\Models\PrestasiSekolah;
use Carbon\Carbon;
use Livewire\Component;

class WidgetPrestasiTerbaru extends Component
{
    public function render()
    {
        $items = collect();

        $siswaList = Prestasi::approved()
            ->with('siswas:id,nama')
            ->orderByDesc('tanggal_perolehan')
            ->limit(5)
            ->get();

        foreach ($siswaList as $p) {
            $items->push([
                'tipe' => 'Siswa',
                'judul' => $p->nama_prestasi,
                'peraih' => $p->daftar_siswa_nama ?: ($p->nama_tim ?: 'Siswa'),
                'capaian' => $p->peringkat ?: '-',
                'tingkat' => $p->tingkat_label,
                'tanggal' => $p->tanggal_perolehan ? Carbon::parse($p->tanggal_perolehan) : null,
            ]);
        }

        $guruList = PrestasiGuru::with('pegawais:id,nama_lengkap')
            ->orderByDesc('tanggal_perolehan')
            ->limit(5)
            ->get();

        foreach ($guruList as $pg) {
            $items->push([
                'tipe' => 'Guru',
                'judul' => $pg->nama_prestasi,
                'peraih' => $pg->daftar_guru_nama ?: ($pg->nama_tim ?: 'Guru'),
                'capaian' => $pg->peringkat ?: '-',
                'tingkat' => $pg->tingkat_label,
                'tanggal' => $pg->tanggal_perolehan ? Carbon::parse($pg->tanggal_perolehan) : null,
            ]);
        }

        $sekolahList = PrestasiSekolah::orderByDesc('tanggal_perolehan')
            ->limit(5)
            ->get();

        foreach ($sekolahList as $ps) {
            $items->push([
                'tipe' => 'Sekolah',
                'judul' => $ps->nama_prestasi,
                'peraih' => $ps->penyelenggara_nama ?: 'Institusi Sekolah',
                'capaian' => $ps->capaian ?: '-',
                'tingkat' => ucfirst((string) $ps->tingkat),
                'tanggal' => $ps->tanggal_perolehan ? Carbon::parse($ps->tanggal_perolehan) : null,
            ]);
        }

        $topFive = $items
            ->sortByDesc(fn ($i) => $i['tanggal']?->timestamp ?? 0)
            ->take(5)
            ->values();

        return view('prestasi::livewire.widget-prestasi-terbaru', [
            'prestasis' => $topFive,
            'publicUrl' => route('web.prestasi.index'),
        ]);
    }
}
