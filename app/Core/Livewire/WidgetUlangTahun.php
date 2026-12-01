<?php

namespace App\Core\Livewire;

use App\Modules\Absensi\Services\DashboardAbsensiService;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use Carbon\Carbon;
use Livewire\Component;

class WidgetUlangTahun extends Component
{
    public string $tab = 'semua';

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['semua', 'gtk', 'siswa'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(DashboardAbsensiService $waHelper)
    {
        $user = auth()->user();
        $canSendWa = $user !== null && (
            $user->isSuperAdmin()
            || ! $user->hasAnyRole(['Siswa', 'Orang Tua'])
            || $user->hasAnyRole(['Kepala Sekolah', 'Kesiswaan', 'Kurikulum', 'Operator', 'Tata Usaha', 'Guru'])
        );

        // Peta 8 hari ke depan (H+0 s/d H+7) berbasis bulan-tanggal agar aman lintas tahun (Des -> Jan) & SQLite/MySQL
        $today = Carbon::today();
        $window = [];
        for ($i = 0; $i <= 7; $i++) {
            $dt = $today->copy()->addDays($i);
            $window[$dt->format('m-d')] = [
                'days_until' => $i,
                'date_label' => $dt->translatedFormat('d M'),
            ];
        }
        // Tangani kelahiran 29 Feb pada tahun non-kabisat saat jendela mencakup 28 Feb
        if (isset($window['02-28']) && ! isset($window['02-29'])) {
            $window['02-29'] = $window['02-28'];
        }

        $items = [];

        $pegawais = Pegawai::where('is_active', true)
            ->whereNotNull('tanggal_lahir')
            ->get(['id', 'nama_lengkap', 'gelar_depan', 'gelar_belakang', 'jenis_gtk', 'jabatan_struktural', 'tanggal_lahir', 'no_hp']);

        foreach ($pegawais as $p) {
            $key = $p->tanggal_lahir->format('m-d');
            if (! isset($window[$key])) {
                continue;
            }
            $meta = $window[$key];
            $nama = $p->nama_gelar;
            $sub = $p->jabatan_struktural ?: ($p->jenis_gtk ?: 'Guru / Tendik');

            $waUrl = null;
            if ($canSendWa) {
                $clean = $waHelper->formatWaNumber($p->no_hp);
                if ($clean) {
                    $msg = "Barakallahu fi umrik Bapak/Ibu {$nama}, selamat ulang tahun! Semoga senantiasa diberi kesehatan, keberkahan, dan kesuksesan.";
                    $waUrl = 'https://wa.me/'.$clean.'?text='.rawurlencode($msg);
                }
            }

            $items[] = [
                'type' => 'gtk',
                'type_label' => 'GTK',
                'nama' => $nama,
                'sub' => $sub,
                'days_until' => $meta['days_until'],
                'date_label' => $meta['date_label'],
                'wa_url' => $waUrl,
            ];
        }

        $siswas = Siswa::with('rombel:id,nama')
            ->where('status', 'aktif')
            ->whereNotNull('tanggal_lahir')
            ->get(['id', 'nama', 'tanggal_lahir', 'hp', 'telepon', 'rombel_id']);

        foreach ($siswas as $s) {
            $key = $s->tanggal_lahir->format('m-d');
            if (! isset($window[$key])) {
                continue;
            }
            $meta = $window[$key];
            $rombelNama = $s->rombel?->nama ?? 'Siswa';

            $waUrl = null;
            if ($canSendWa) {
                $clean = $waHelper->formatWaNumber($s->hp ?: $s->telepon);
                if ($clean) {
                    $msg = "Selamat ulang tahun {$s->nama} ({$rombelNama})! Semoga panjang umur, sehat selalu, dan semakin berprestasi.";
                    $waUrl = 'https://wa.me/'.$clean.'?text='.rawurlencode($msg);
                }
            }

            $items[] = [
                'type' => 'siswa',
                'type_label' => 'Siswa',
                'nama' => $s->nama,
                'sub' => $rombelNama,
                'days_until' => $meta['days_until'],
                'date_label' => $meta['date_label'],
                'wa_url' => $waUrl,
            ];
        }

        usort($items, function (array $a, array $b) {
            $aTypeRank = $a['type'] === 'gtk' ? 0 : 1;
            $bTypeRank = $b['type'] === 'gtk' ? 0 : 1;

            return ($a['days_until'] <=> $b['days_until'])
                ?: ($aTypeRank <=> $bTypeRank)
                ?: strcmp($a['nama'], $b['nama']);
        });

        $counts = [
            'semua' => count($items),
            'gtk' => count(array_filter($items, fn ($i) => $i['type'] === 'gtk')),
            'siswa' => count(array_filter($items, fn ($i) => $i['type'] === 'siswa')),
        ];

        $filtered = $this->tab === 'semua'
            ? $items
            : array_values(array_filter($items, fn ($i) => $i['type'] === $this->tab));

        return view('livewire.widget-ulang-tahun', [
            'items' => $filtered,
            'counts' => $counts,
            'canSendWa' => $canSendWa,
        ]);
    }
}
