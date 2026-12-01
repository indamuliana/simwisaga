<?php

namespace App\Modules\Kepesantrenan\Livewire;

use App\Core\Concerns\GuardsPermission;
use App\Modules\Kepesantrenan\Models\PesantrenKamar;
use App\Modules\Kepesantrenan\Models\PesantrenSholatPresensi;
use App\Modules\Kepesantrenan\Models\PesantrenSholatPresensiDetail;
use App\Modules\Kesiswaan\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Absen Sholat Santri')]
class AbsenSholatIndex extends Component
{
    use GuardsPermission;

    public string $activeTab = 'input'; // 'input' | 'rekap'

    // Tab 1: Input Absen Sholat
    public string $tanggal = '';

    public string $waktuSholat = 'tahajud'; // tahajud, maghrib, isya

    public string $filterKamar = ''; // '', 'none', atau kamar_id

    public string $filterGender = ''; // '', 'L', 'P'

    public string $search = '';

    public string $sesiCatatan = '';

    // [siswa_id => 'H'|'T'|'S'|'I'|'A'] — kosong/unset berarti Belum Diabsen
    public array $absensiMap = [];

    public array $absensiNotes = [];

    // Tab 2: Rekap Absen Sholat
    public string $rekapSubTab = 'siswa'; // 'siswa' | 'kamar'

    public string $rekapTanggalMulai = '';

    public string $rekapTanggalSelesai = '';

    public string $rekapWaktuSholat = '';

    public string $rekapKamarId = '';

    public string $rekapGender = '';

    public string $rekapSearchSiswa = '';

    // Modal Detail Riwayat Santri
    public bool $showDetailModal = false;

    public ?int $selectedDetailSiswaId = null;

    public function mount(): void
    {
        $this->guard('pesantren.sholat.lihat');

        $today = now()->toDateString();
        $this->tanggal = $today;
        $this->rekapTanggalMulai = now()->startOfMonth()->toDateString();
        $this->rekapTanggalSelesai = $today;

        $this->loadData();
    }

    public function getCanInputProperty(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isSuperAdmin() || $user->can('pesantren.sholat.input'));
    }

    public function updatedTanggal(): void
    {
        if (! $this->isValidDate($this->tanggal)) {
            $this->tanggal = now()->toDateString();
        }

        $this->loadData();
    }

    public function updatedWaktuSholat(): void
    {
        if (! array_key_exists($this->waktuSholat, PesantrenSholatPresensi::WAKTU_SHOLAT_OPTIONS)) {
            $this->waktuSholat = 'tahajud';
        }

        $this->loadData();
    }

    public function loadData(): void
    {
        if (! $this->isValidDate($this->tanggal)) {
            $this->absensiMap = [];
            $this->absensiNotes = [];
            $this->sesiCatatan = '';

            return;
        }

        $existing = PesantrenSholatPresensi::with('details')
            ->whereDate('tanggal', $this->tanggal)
            ->where('waktu_sholat', $this->waktuSholat)
            ->first();

        $map = [];
        $notes = [];
        $this->sesiCatatan = $existing?->catatan ?? '';

        if ($existing) {
            foreach ($existing->details as $d) {
                $map[$d->siswa_id] = $d->status;
                $notes[$d->siswa_id] = $d->catatan ?? '';
            }
        }

        $this->absensiMap = $map;
        $this->absensiNotes = $notes;
    }

    public function setStatus(int $siswaId, string $status): void
    {
        $this->guard('pesantren.sholat.input');

        if (! array_key_exists($status, PesantrenSholatPresensi::STATUS_OPTIONS)) {
            return;
        }

        if (! $this->baseUnggulanSiswaQuery()->where('id', $siswaId)->exists()) {
            return;
        }

        $this->absensiMap[$siswaId] = $status;
    }

    public function resetStatus(int $siswaId): void
    {
        $this->guard('pesantren.sholat.input');

        unset($this->absensiMap[$siswaId], $this->absensiNotes[$siswaId]);
    }

    /**
     * Isi status Hadir ('H') pada santri yang sedang tampil dan belum diabsen, tanpa menimpa status yang sudah diisi.
     */
    public function hadirSemua(): void
    {
        $this->guard('pesantren.sholat.input');

        $filteredIds = $this->filteredInputSiswasQuery()->pluck('id');
        foreach ($filteredIds as $siswaId) {
            if (empty($this->absensiMap[$siswaId])) {
                $this->absensiMap[$siswaId] = 'H';
            }
        }
    }

    public function save(): void
    {
        $this->guard('pesantren.sholat.input');

        $this->validate([
            'tanggal' => ['required', 'date'],
            'waktuSholat' => ['required', Rule::in(array_keys(PesantrenSholatPresensi::WAKTU_SHOLAT_OPTIONS))],
            'sesiCatatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $allowedStatuses = array_keys(PesantrenSholatPresensi::STATUS_OPTIONS);
        $validSiswaIds = $this->baseUnggulanSiswaQuery()->pluck('id')->all();

        DB::transaction(function () use ($allowedStatuses, $validSiswaIds): void {
            $presensi = PesantrenSholatPresensi::whereDate('tanggal', $this->tanggal)
                ->where('waktu_sholat', $this->waktuSholat)
                ->first();

            $filledIds = [];
            foreach ($validSiswaIds as $siswaId) {
                $status = $this->absensiMap[$siswaId] ?? null;
                if ($status && in_array($status, $allowedStatuses, true)) {
                    $filledIds[$siswaId] = $status;
                }
            }

            // Bila tidak ada detail sama sekali & catatan kosong, hapus header kosong agar hitungan pertemuan tetap akurat
            $catatanSesi = trim($this->sesiCatatan);
            if (empty($filledIds) && $catatanSesi === '') {
                if ($presensi) {
                    $presensi->delete();
                }

                return;
            }

            if (! $presensi) {
                $presensi = PesantrenSholatPresensi::create([
                    'tanggal' => $this->tanggal,
                    'waktu_sholat' => $this->waktuSholat,
                    'catatan' => $catatanSesi !== '' ? $catatanSesi : null,
                    'created_by' => auth()->id(),
                ]);
            } else {
                $presensi->update([
                    'catatan' => $catatanSesi !== '' ? $catatanSesi : null,
                ]);
            }

            $unmarkedIds = array_values(array_diff($validSiswaIds, array_keys($filledIds)));
            if (! empty($unmarkedIds)) {
                PesantrenSholatPresensiDetail::where('presensi_id', $presensi->id)
                    ->whereIn('siswa_id', $unmarkedIds)
                    ->delete();
            }

            foreach ($filledIds as $siswaId => $status) {
                $note = trim((string) ($this->absensiNotes[$siswaId] ?? ''));

                PesantrenSholatPresensiDetail::updateOrCreate(
                    [
                        'presensi_id' => $presensi->id,
                        'siswa_id' => $siswaId,
                    ],
                    [
                        'status' => $status,
                        'catatan' => $note !== '' ? mb_substr($note, 0, 255) : null,
                    ]
                );
            }
        });

        $waktuLabel = PesantrenSholatPresensi::waktuLabel($this->waktuSholat);
        session()->flash('message', "Absen sholat {$waktuLabel} tanggal " . Carbon::parse($this->tanggal)->translatedFormat('d M Y') . ' berhasil disimpan.');
    }

    public function setDatePreset(string $preset): void
    {
        [$this->rekapTanggalMulai, $this->rekapTanggalSelesai] = match ($preset) {
            'today' => [now()->toDateString(), now()->toDateString()],
            'week' => [now()->subDays(6)->toDateString(), now()->toDateString()],
            'last_month' => [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()],
            default => [now()->startOfMonth()->toDateString(), now()->toDateString()],
        };
    }

    public function openDetailSiswa(int $siswaId): void
    {
        $this->selectedDetailSiswaId = $siswaId;
        $this->showDetailModal = true;
    }

    public function closeDetailSiswa(): void
    {
        $this->showDetailModal = false;
        $this->selectedDetailSiswaId = null;
    }

    protected function isValidDate(?string $date): bool
    {
        if (! $date) {
            return false;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);

            return $parsed !== false && $parsed->format('Y-m-d') === $date;
        } catch (\Throwable) {
            return false;
        }
    }

    protected function baseUnggulanSiswaQuery(): Builder
    {
        return Siswa::query()
            ->where('is_active', true)
            ->whereHas('program', fn (Builder $q) => $q->where('kode', 'UNG'));
    }

    protected function applySiswaFilters(Builder $query, string $kamarFilter, string $genderFilter, string $searchTerm): Builder
    {
        return $query
            ->when($kamarFilter === 'none', fn (Builder $q) => $q->whereDoesntHave('pesantrenKamars'))
            ->when($kamarFilter !== '' && $kamarFilter !== 'none', fn (Builder $q) => $q->whereHas('pesantrenKamars', fn (Builder $kq) => $kq->where('pesantren_kamars.id', (int) $kamarFilter)))
            ->when(in_array($genderFilter, ['L', 'P'], true), fn (Builder $q) => $q->where('jk', $genderFilter))
            ->when(trim($searchTerm) !== '', function (Builder $q) use ($searchTerm): void {
                $term = '%' . trim($searchTerm) . '%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('nama', 'like', $term)
                        ->orWhere('nisn', 'like', $term)
                        ->orWhere('nipd', 'like', $term);
                });
            });
    }

    protected function filteredInputSiswasQuery(): Builder
    {
        return $this->applySiswaFilters(
            $this->baseUnggulanSiswaQuery(),
            $this->filterKamar,
            $this->filterGender,
            $this->search
        );
    }

    protected function aggregateAttendanceForIds(Collection $siswaIds, Collection $siswaStats): array
    {
        $totalSesi = 0;
        $h = 0;
        $t = 0;
        $s = 0;
        $i = 0;
        $a = 0;

        foreach ($siswaIds as $sid) {
            if (isset($siswaStats[$sid])) {
                $st = $siswaStats[$sid];
                $totalSesi += (int) $st->total_sesi;
                $h += (int) $st->total_h;
                $t += (int) $st->total_t;
                $s += (int) $st->total_s;
                $i += (int) $st->total_i;
                $a += (int) $st->total_a;
            }
        }

        return [
            'total_sesi' => $totalSesi,
            'h' => $h,
            't' => $t,
            's' => $s,
            'i' => $i,
            'a' => $a,
            'persen' => $totalSesi > 0 ? round((($h + $t) / $totalSesi) * 100, 1) : 0,
        ];
    }

    public function render()
    {
        $kamars = PesantrenKamar::orderBy('nama_kamar')->get(['id', 'nama_kamar', 'gedung', 'jenis_kelamin']);

        // Data Tab 1: Input Absen Sholat
        $inputSiswas = collect();
        $summaryCounts = [
            'total' => 0,
            'H' => 0,
            'T' => 0,
            'S' => 0,
            'I' => 0,
            'A' => 0,
            'belum' => 0,
        ];

        if ($this->activeTab === 'input') {
            $inputSiswas = $this->filteredInputSiswasQuery()
                ->with(['rombel', 'pesantrenKamars'])
                ->orderBy('nama')
                ->get();

            $summaryCounts['total'] = $inputSiswas->count();
            foreach ($inputSiswas as $sis) {
                $st = $this->absensiMap[$sis->id] ?? null;
                if ($st && isset($summaryCounts[$st])) {
                    $summaryCounts[$st]++;
                } else {
                    $summaryCounts['belum']++;
                }
            }
        }

        // Data Tab 2: Rekap Absen Sholat
        $rekapSiswas = collect();
        $rekapKamars = collect();
        $globalStats = null;
        $globalPersen = 0;
        $detailSiswa = null;
        $detailPresensis = collect();

        if ($this->activeTab === 'rekap') {
            $startDate = $this->isValidDate($this->rekapTanggalMulai) ? $this->rekapTanggalMulai : now()->startOfMonth()->toDateString();
            $endDate = $this->isValidDate($this->rekapTanggalSelesai) ? $this->rekapTanggalSelesai : now()->toDateString();
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            $baseDetailQuery = PesantrenSholatPresensiDetail::query()
                ->whereHas('presensi', function (Builder $q) use ($startDate, $endDate): void {
                    $q->whereDate('tanggal', '>=', $startDate)
                        ->whereDate('tanggal', '<=', $endDate);
                    if ($this->rekapWaktuSholat !== '') {
                        $q->whereRaw('LOWER(waktu_sholat) = ?', [strtolower($this->rekapWaktuSholat)]);
                    }
                })
                ->whereHas('siswa', fn (Builder $sq) => $this->applySiswaFilters(
                    $sq->where('is_active', true)->whereHas('program', fn (Builder $p) => $p->where('kode', 'UNG')),
                    $this->rekapKamarId,
                    $this->rekapGender,
                    ''
                ));

            $globalStats = (clone $baseDetailQuery)
                ->selectRaw("
                    COUNT(*) as total_records,
                    COUNT(DISTINCT presensi_id) as total_pertemuan,
                    SUM(CASE WHEN status = 'H' THEN 1 ELSE 0 END) as total_h,
                    SUM(CASE WHEN status = 'T' THEN 1 ELSE 0 END) as total_t,
                    SUM(CASE WHEN status = 'S' THEN 1 ELSE 0 END) as total_s,
                    SUM(CASE WHEN status = 'I' THEN 1 ELSE 0 END) as total_i,
                    SUM(CASE WHEN status = 'A' THEN 1 ELSE 0 END) as total_a
                ")
                ->first();

            $globalPersen = ($globalStats && $globalStats->total_records > 0)
                ? round((($globalStats->total_h + $globalStats->total_t) / $globalStats->total_records) * 100, 1)
                : 0;

            $siswaStats = (clone $baseDetailQuery)
                ->selectRaw("
                    siswa_id,
                    COUNT(*) as total_sesi,
                    SUM(CASE WHEN status = 'H' THEN 1 ELSE 0 END) as total_h,
                    SUM(CASE WHEN status = 'T' THEN 1 ELSE 0 END) as total_t,
                    SUM(CASE WHEN status = 'S' THEN 1 ELSE 0 END) as total_s,
                    SUM(CASE WHEN status = 'I' THEN 1 ELSE 0 END) as total_i,
                    SUM(CASE WHEN status = 'A' THEN 1 ELSE 0 END) as total_a
                ")
                ->groupBy('siswa_id')
                ->get()
                ->keyBy('siswa_id');

            $rekapSiswas = $this->applySiswaFilters(
                $this->baseUnggulanSiswaQuery(),
                $this->rekapKamarId,
                $this->rekapGender,
                $this->rekapSearchSiswa
            )
                ->with(['rombel', 'pesantrenKamars'])
                ->orderBy('nama')
                ->get()
                ->map(function (Siswa $s) use ($siswaStats): object {
                    $agg = $this->aggregateAttendanceForIds(collect([$s->id]), $siswaStats);

                    return (object) [
                        'id' => $s->id,
                        'nama' => $s->nama,
                        'nisn' => $s->nisn,
                        'jk' => $s->jk,
                        'rombel' => $s->rombel?->nama ?? '-',
                        'kamar' => $s->pesantrenKamars->first()?->nama_kamar ?? 'Belum Masuk Kamar',
                        ...$agg,
                    ];
                });

            $rekapKamars = PesantrenKamar::with(['musrif', 'siswas' => function ($q): void {
                $q->where('is_active', true)
                    ->whereHas('program', fn (Builder $p) => $p->where('kode', 'UNG'))
                    ->when(in_array($this->rekapGender, ['L', 'P'], true), fn (Builder $sq) => $sq->where('jk', $this->rekapGender));
            }])
                ->when($this->rekapKamarId !== '' && $this->rekapKamarId !== 'none', fn (Builder $q) => $q->where('id', (int) $this->rekapKamarId))
                ->when(in_array($this->rekapGender, ['L', 'P'], true), fn (Builder $q) => $q->where('jenis_kelamin', $this->rekapGender))
                ->orderBy('nama_kamar')
                ->get()
                ->map(function (PesantrenKamar $k) use ($siswaStats): object {
                    $siswaIds = $k->siswas->pluck('id');
                    $agg = $this->aggregateAttendanceForIds($siswaIds, $siswaStats);

                    return (object) [
                        'id' => $k->id,
                        'nama_kamar' => $k->nama_kamar,
                        'gedung' => $k->gedung ?? '-',
                        'musrif' => $k->musrif?->nama_lengkap ?? '-',
                        'total_santri' => $siswaIds->count(),
                        ...$agg,
                    ];
                });

            if ($this->showDetailModal && $this->selectedDetailSiswaId) {
                $detailSiswa = Siswa::with(['rombel', 'rayon', 'pesantrenKamars'])->find($this->selectedDetailSiswaId);
                $detailPresensis = PesantrenSholatPresensiDetail::where('siswa_id', $this->selectedDetailSiswaId)
                    ->whereHas('presensi', function (Builder $q) use ($startDate, $endDate): void {
                        $q->whereDate('tanggal', '>=', $startDate)
                            ->whereDate('tanggal', '<=', $endDate);
                        if ($this->rekapWaktuSholat !== '') {
                            $q->whereRaw('LOWER(waktu_sholat) = ?', [strtolower($this->rekapWaktuSholat)]);
                        }
                    })
                    ->with('presensi')
                    ->get()
                    ->sortByDesc(fn ($d) => sprintf('%s-%s', $d->presensi?->tanggal?->format('Y-m-d') ?? '', $d->presensi?->waktu_sholat ?? ''));
            }
        }

        return view('kepesantrenan::livewire.absen-sholat-index', [
            'kamars' => $kamars,
            'inputSiswas' => $inputSiswas,
            'summaryCounts' => $summaryCounts,
            'rekapSiswas' => $rekapSiswas,
            'rekapKamars' => $rekapKamars,
            'globalStats' => $globalStats,
            'globalPersen' => $globalPersen,
            'detailSiswa' => $detailSiswa,
            'detailPresensis' => $detailPresensis,
        ]);
    }
}
