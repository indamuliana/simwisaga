<?php

namespace App\Core\Livewire;

use App\Modules\Keuangan\Models\PembayaranOnline;
use App\Modules\PortalSiswa\Models\PengajuanBeasiswa;
use App\Modules\PortalSiswa\Models\PengajuanPerbaikanDataSiswa;
use App\Modules\Prestasi\Models\Prestasi;
use App\Modules\Sarpras\Models\Peminjaman;
use App\Modules\Sarpras\Models\Pengajuan;
use Livewire\Component;

class WidgetAntreanVerifikasi extends Component
{
    public function render()
    {
        $user = auth()->user();
        if (! $user) {
            return '<div></div>';
        }

        $candidates = [
            [
                'permission' => 'kesiswaan.siswa.edit',
                'label' => 'Perbaikan Data Siswa',
                'count' => fn () => PengajuanPerbaikanDataSiswa::where('status', PengajuanPerbaikanDataSiswa::STATUS_MENUNGGU)->count(),
                'route' => route('kesiswaan.verifikasi-perbaikan'),
                'color' => 'blue',
            ],
            [
                'permission' => 'beasiswa_ota.kelola',
                'label' => 'Pengajuan Beasiswa OTA',
                'count' => fn () => PengajuanBeasiswa::where('status', PengajuanBeasiswa::STATUS_MENUNGGU)->count(),
                'route' => route('beasiswa-ota.verifikasi-pengajuan'),
                'color' => 'purple',
            ],
            [
                'permission' => 'keuangan.verifikasi',
                'label' => 'Verifikasi Pembayaran Online',
                'count' => fn () => PembayaranOnline::where('status', 'menunggu')->count(),
                'route' => route('keuangan.verifikasi'),
                'color' => 'emerald',
            ],
            [
                'permission' => 'prestasi.verifikasi',
                'label' => 'Verifikasi Prestasi Siswa',
                'count' => fn () => Prestasi::pending()->count(),
                'route' => route('prestasi.verifikasi'),
                'color' => 'amber',
            ],
            [
                'permission' => 'sarpras.pengajuan.lihat',
                'label' => 'Pengajuan Sarpras',
                'count' => fn () => Pengajuan::whereIn('status', ['Diajukan', 'Review Sarpras'])->count(),
                'route' => route('sarpras.pengajuan'),
                'color' => 'indigo',
            ],
            [
                'permission' => 'sarpras.peminjaman.lihat',
                'label' => 'Peminjaman Aset Terlambat',
                'count' => fn () => Peminjaman::where('status', 'Terlambat')->count(),
                'route' => route('sarpras.peminjaman'),
                'color' => 'rose',
            ],
        ];

        $queues = collect($candidates)
            ->filter(fn (array $q) => $user->isSuperAdmin() || $user->can($q['permission']))
            ->map(fn (array $q) => [
                'label' => $q['label'],
                'count' => ($q['count'])(),
                'route' => $q['route'],
                'color' => $q['color'],
            ])
            ->values()
            ->all();

        if (empty($queues)) {
            return '<div></div>';
        }

        $totalPending = array_sum(array_column($queues, 'count'));

        return view('livewire.widget-antrean-verifikasi', [
            'queues' => $queues,
            'totalPending' => $totalPending,
        ]);
    }
}
