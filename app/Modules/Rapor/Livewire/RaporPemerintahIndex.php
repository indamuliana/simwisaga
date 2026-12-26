<?php

namespace App\Modules\Rapor\Livewire;

use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class RaporPemerintahIndex extends Component
{
    #[Url]
    public string $filterScope = 'rombel'; // 'rombel' atau 'rayon'

    #[Url]
    public ?int $selectedRombelId = null;

    #[Url]
    public ?int $selectedRayonId = null;

    #[Url]
    public ?int $selectedSemesterId = null;

    public string $search = '';
    public string $printTanggal = '';

    // Modal Action
    public bool $showPrintModal = false;
    public ?int $printSiswaId = null;

    // Modal Cetak Custom
    public bool $showCustomPrintModal = false;
    public string $customPrintDoc = 'pemerintah';
    public string $customSortBy = 'rombel';
    public array $customRombelIds = [];
    public array $customRayonIds = [];

    public bool $canSelectAll = false;

    public function mount()
    {
        $this->printTanggal = date('Y-m-d');
        $activeTa = AcademicContext::currentTahunAjaran();
        $currentSem = AcademicContext::currentSemester();

        if ($currentSem) {
            $this->selectedSemesterId = $currentSem->id;
        }

        $user = auth()->user();
        $this->canSelectAll = $user && ($user->isSuperAdmin() || $user->hasRole('Super Admin') || $user->hasRole('Admin') || $user->hasRole('Kurikulum') || $user->hasRole('Kepala Sekolah') || $user->hasRole('Operator'));

        $rombels = $this->availableRombels;
        $rayons = $this->availableRayons;

        if ($rombels->isNotEmpty() && !$this->selectedRombelId) {
            $this->selectedRombelId = $rombels->first()->id;
        }

        if ($rayons->isNotEmpty() && !$this->selectedRayonId) {
            $this->selectedRayonId = $rayons->first()->id;
        }
    }

    public function getAvailableSemestersProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        if (!$activeTa) return collect();

        return Semester::where('tahun_ajaran_id', $activeTa->id)
            ->orderBy('semester')
            ->get();
    }

    public function getAvailableRombelsProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        if (!$activeTa) return collect();

        if ($this->canSelectAll) {
            return Rombel::where('tahun_ajaran_id', $activeTa->id)
                ->orderBy('tingkat')
                ->orderBy('nama')
                ->get();
        }

        $user = auth()->user();
        $pegawai = Pegawai::where('user_id', $user?->id)->first();
        if ($pegawai) {
            $myRombels = Rombel::where('wali_kelas_id', $pegawai->id)
                ->where('tahun_ajaran_id', $activeTa->id)
                ->orderBy('tingkat')
                ->orderBy('nama')
                ->get();

            if ($myRombels->isNotEmpty()) {
                return $myRombels;
            }
        }

        return Rombel::where('tahun_ajaran_id', $activeTa->id)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();
    }

    public function getAvailableRayonsProperty()
    {
        if ($this->canSelectAll) {
            return Rayon::with('pembimbing.pegawai')->orderBy('nama')->get();
        }

        $user = auth()->user();
        $myRayons = Rayon::with('pembimbing.pegawai')->where('pembimbing_id', $user?->id)->orderBy('nama')->get();
        if ($myRayons->isNotEmpty()) {
            return $myRayons;
        }

        return Rayon::with('pembimbing.pegawai')->orderBy('nama')->get();
    }

    public function getSiswasProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        $query = Siswa::with(['rombel.jurusan', 'rayon.pembimbing.pegawai'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));

        if ($this->filterScope === 'rayon') {
            if (!$this->selectedRayonId) {
                return collect();
            }
            $query->where('rayon_id', $this->selectedRayonId);
            if ($activeTa) {
                $query->whereHas('rombel', fn ($rq) => $rq->where('tahun_ajaran_id', $activeTa->id));
            }
        } else {
            if (!$this->selectedRombelId) {
                return collect();
            }
            $query->inRombel((int) $this->selectedRombelId);
        }

        if (!empty(trim($this->search))) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('nama', 'like', $term)
                    ->orWhere('nisn', 'like', $term)
                    ->orWhere('nipd', 'like', $term);
            });
        }

        return $query->orderBy('nama')->get();
    }

    public function openPrintModal(int $siswaId): void
    {
        $this->printSiswaId = $siswaId;
        $this->showPrintModal = true;
    }

    public function closePrintModal(): void
    {
        $this->showPrintModal = false;
        $this->printSiswaId = null;
    }

    public function getSiswaPrintProperty(): ?Siswa
    {
        return $this->printSiswaId ? Siswa::find($this->printSiswaId) : null;
    }

    public function openCustomPrintModal(): void
    {
        $this->customPrintDoc = 'pemerintah';
        $this->customSortBy = $this->filterScope === 'rayon' ? 'rayon' : 'rombel';
        $this->customRombelIds = ($this->filterScope === 'rombel' && $this->selectedRombelId)
            ? [(string) $this->selectedRombelId]
            : [];
        $this->customRayonIds = ($this->filterScope === 'rayon' && $this->selectedRayonId)
            ? [(string) $this->selectedRayonId]
            : [];
        $this->showCustomPrintModal = true;
    }

    public function closeCustomPrintModal(): void
    {
        $this->showCustomPrintModal = false;
    }

    public function selectCustomRombelPreset(string $preset): void
    {
        if ($preset === 'none') {
            $this->customRombelIds = [];
            return;
        }
        $rombels = $this->availableRombels;
        if ($preset !== 'all') {
            $rombels = $rombels->filter(fn ($r) => strtoupper((string) $r->tingkat) === strtoupper($preset));
        }
        $this->customRombelIds = $rombels->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }

    public function selectCustomRayonPreset(string $preset): void
    {
        if ($preset === 'none') {
            $this->customRayonIds = [];
            return;
        }
        $this->customRayonIds = $this->availableRayons->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }

    public function getCustomPrintSiswasCountProperty(): int
    {
        $rombelIds = array_values(array_unique(array_filter(array_map('intval', $this->customRombelIds))));
        $rayonIds = array_values(array_unique(array_filter(array_map('intval', $this->customRayonIds))));

        if (empty($rombelIds) && empty($rayonIds)) {
            return 0;
        }

        $activeTa = AcademicContext::currentTahunAjaran();
        $query = Siswa::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));

        if (! empty($rombelIds)) {
            $query->inRombels($rombelIds);
        } elseif ($activeTa) {
            $query->whereHas('rombel', fn ($rq) => $rq->where('tahun_ajaran_id', $activeTa->id));
        }

        if (! empty($rayonIds)) {
            $query->whereIn('rayon_id', $rayonIds);
        }

        if ($this->customPrintDoc === 'pkl') {
            $query->whereHas('rombel', fn ($rq) => $rq->whereRaw('UPPER(tingkat) = ?', ['XII']));
        }

        return $query->count();
    }

    public function getCustomPrintUrlProperty(): string
    {
        $routeName = $this->customPrintDoc === 'pkl' ? 'rapor.cetak-massal.pkl' : 'rapor.cetak-massal.pemerintah';
        $rombelIds = array_values(array_unique(array_filter(array_map('intval', $this->customRombelIds))));
        $rayonIds = array_values(array_unique(array_filter(array_map('intval', $this->customRayonIds))));

        $params = [
            'rombel_ids' => $rombelIds,
            'rayon_ids' => $rayonIds,
            'sort_by' => $this->customSortBy,
            'semester_id' => $this->selectedSemesterId,
            'tanggal' => $this->printTanggal,
        ];
        if ($this->customPrintDoc === 'gabungan') {
            $params['include_pkl'] = 1;
        }

        return route($routeName, $params);
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $currentRombel = $this->filterScope === 'rombel' && $this->selectedRombelId ? Rombel::find($this->selectedRombelId) : null;
        $currentRayon = $this->filterScope === 'rayon' && $this->selectedRayonId ? Rayon::find($this->selectedRayonId) : null;
        $currentSemester = $this->selectedSemesterId ? Semester::find($this->selectedSemesterId) : null;

        $siswas = $this->siswas;
        $isRombelXii = $currentRombel && strtoupper((string) $currentRombel->tingkat) === 'XII';
        $hasXiiInList = $siswas->contains(fn ($s) => strtoupper((string) ($s->rombel?->tingkat ?? '')) === 'XII');

        return view('rapor::livewire.rapor-pemerintah-index', [
            'currentRombel' => $currentRombel,
            'currentRayon' => $currentRayon,
            'currentSemester' => $currentSemester,
            'siswas' => $siswas,
            'isRombelXii' => $isRombelXii,
            'hasXiiInList' => $hasXiiInList,
        ]);
    }
}
