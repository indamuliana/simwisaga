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

        $queues = [];
        $allow = fn (string $perm): bool => $user->isSuperAdmin() || $user->can($perm);

        if ($allow('kesiswaan.siswa.edit')) {
            $count = PengajuanPerbaikanDataSiswa::where('status', PengajuanPerbaikanDataSiswa::STATUS_MENUNGGU)->count();
            $queues[] = [
                'label' => 'Perbaikan Data Siswa',
                'count' => $count,
                'route' => route('kesiswaan.verifikasi-perbaikan'),
                'color' => 'blue',
            ];
        }

        if ($allow('beasiswa_ota.kelola')) {
            $count = PengajuanBeasiswa::where('status', PengajuanBeasiswa::STATUS_MENUNGGU)->count();
            $queues[] = [
                'label' => 'Pengajuan Beasiswa OTA',
                'count' => $count,
                'route' => route('beasiswa-ota.verifikasi-pengajuan'),
                'color' => 'purple',
            ];
        }

        if ($allow('keuangan.verifikasi')) {
            $count = PembayaranOnline::where('status', 'menunggu')->count();
            $queues[] = [
                'label' => 'Verifikasi Pembayaran Online',
                'count' => $count,
                'route' => route('keuangan.verifikasi'),
                'color' => 'emerald',
            ];
        }

        if ($allow('prestasi.verifikasi')) {
            $count = Prestasi::pending()->count();
            $queues[] = [
                'label' => 'Verifikasi Prestasi Siswa',
                'count' => $count,
                'route' => route('prestasi.verifikasi'),
                'color' => 'amber',
            ];
        }

        if ($allow('sarpras.pengajuan.lihat')) {
            $count = Pengajuan::whereIn('status', ['Diajukan', 'Review Sarpras'])->count();
            $queues[] = [
                'label' => 'Pengajuan Sarpras',
                'count' => $count,
                'route' => route('sarpras.pengajuan'),
                'color' => 'indigo',
            ];
        }

        if ($allow('sarpras.peminjaman.lihat')) {
            $count = Peminjaman::where('status', 'Terlambat')->count();
            $queues[] = [
                'label' => 'Peminjaman Aset Terlambat',
                'count' => $count,
                'route' => route('sarpras.peminjaman'),
                'color' => 'rose',
            ];
        }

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
