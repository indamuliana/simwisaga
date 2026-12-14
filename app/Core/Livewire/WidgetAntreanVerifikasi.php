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
        if (! $user || ! $user->canViewFullDashboard()) {
            return '<div></div>';
        }

        $queues = [
            [
                'label' => 'Perbaikan Data Siswa',
                'count' => PengajuanPerbaikanDataSiswa::where('status', PengajuanPerbaikanDataSiswa::STATUS_MENUNGGU)->count(),
                'route' => route('kesiswaan.verifikasi-perbaikan'),
                'color' => 'blue',
            ],
            [
                'label' => 'Pengajuan Beasiswa OTA',
                'count' => PengajuanBeasiswa::where('status', PengajuanBeasiswa::STATUS_MENUNGGU)->count(),
                'route' => route('beasiswa-ota.verifikasi-pengajuan'),
                'color' => 'purple',
            ],
            [
                'label' => 'Verifikasi Pembayaran Online',
                'count' => PembayaranOnline::where('status', 'menunggu')->count(),
                'route' => route('keuangan.verifikasi'),
                'color' => 'emerald',
            ],
            [
                'label' => 'Verifikasi Prestasi Siswa',
                'count' => Prestasi::pending()->count(),
                'route' => route('prestasi.verifikasi'),
                'color' => 'amber',
            ],
            [
                'label' => 'Pengajuan Sarpras',
                'count' => Pengajuan::whereIn('status', ['Diajukan', 'Review Sarpras'])->count(),
                'route' => route('sarpras.pengajuan'),
                'color' => 'indigo',
            ],
            [
                'label' => 'Peminjaman Aset Terlambat',
                'count' => Peminjaman::where('status', 'Terlambat')->count(),
                'route' => route('sarpras.peminjaman'),
                'color' => 'rose',
            ],
        ];

        $totalPending = array_sum(array_column($queues, 'count'));

        return view('livewire.widget-antrean-verifikasi', [
            'queues' => $queues,
            'totalPending' => $totalPending,
        ]);
    }
}
