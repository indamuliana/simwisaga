<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Services\PklScoreService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class PklMasterIndex extends Component
{
    #[Url]
    public string $activeTab = 'periode'; // 'periode' | 'tp'

    #[Url]
    public ?int $selectedSemesterId = null;

    #[Url]
    public ?int $selectedJurusanId = null;

    // Form Periode
    public ?int $editPeriodeId = null;
    public string $periodeNama = '';
    public ?string $periodeMulai = null;
    public ?string $periodeSelesai = null;
    public int $bobotDudi = 60;
    public int $bobotSidang = 40;
    public float $periodeKkm = 75;
    public bool $periodeActive = true;

    // Form TP
    public ?int $editTpId = null;
    public string $tpElemen = 'soft_skills';
    public string $tpKode = 'TP 1';
    public string $tpDeskripsi = '';
    public int $tpUrutan = 1;

    public function mount(): void
    {
        if ($this->activeTab === 'dudi') {
            $this->redirect(route('pkl.dudi-mou'));
            return;
        }

        if (! in_array($this->activeTab, ['periode', 'tp'], true)) {
            $this->activeTab = 'periode';
        }

        $sem = AcademicContext::currentSemester() ?? Semester::orderByDesc('id')->first();
        $this->selectedSemesterId ??= $sem?->id;
        $this->selectedJurusanId ??= Jurusan::where('is_active', true)->orderBy('id')->value('id');
    }

    private function authorizeKelola(): void
    {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses mengelola master PKL.');
    }

    // --- PERIODE ---
    public function savePeriode(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'selectedSemesterId' => 'required|exists:semesters,id',
            'periodeNama' => 'required|string|max:150',
            'periodeMulai' => 'nullable|date',
            'periodeSelesai' => 'nullable|date|after_or_equal:periodeMulai',
            'bobotDudi' => 'required|integer|min:0|max:100',
            'bobotSidang' => 'required|integer|min:0|max:100',
            'periodeKkm' => 'required|numeric|min:0|max:100',
        ]);

        if (($this->bobotDudi + $this->bobotSidang) !== 100) {
            $this->addError('bobotDudi', 'Jumlah Bobot DUDI + Bobot Sidang harus tepat 100%.');
            return;
        }

        PklPeriode::updateOrCreate(
            ['id' => $this->editPeriodeId],
            [
                'semester_id' => $this->selectedSemesterId,
                'nama' => trim($this->periodeNama),
                'tanggal_mulai_default' => $this->periodeMulai ?: null,
                'tanggal_selesai_default' => $this->periodeSelesai ?: null,
                'bobot_dudi' => $this->bobotDudi,
                'bobot_sidang' => $this->bobotSidang,
                'kkm' => $this->periodeKkm,
                'is_active' => $this->periodeActive,
            ]
        );

        $this->resetPeriodeForm();
        session()->flash('pkl_success', 'Periode PKL berhasil disimpan.');
    }

    public function editPeriode(int $id): void
    {
        $p = PklPeriode::findOrFail($id);
        $this->editPeriodeId = $p->id;
        $this->selectedSemesterId = $p->semester_id;
        $this->periodeNama = $p->nama;
        $this->periodeMulai = $p->tanggal_mulai_default?->format('Y-m-d');
        $this->periodeSelesai = $p->tanggal_selesai_default?->format('Y-m-d');
        $this->bobotDudi = (int) $p->bobot_dudi;
        $this->bobotSidang = (int) $p->bobot_sidang;
        $this->periodeKkm = (float) $p->kkm;
        $this->periodeActive = (bool) $p->is_active;
    }

    public function deletePeriode(int $id): void
    {
        $this->authorizeKelola();
        PklPeriode::where('id', $id)->delete();
        session()->flash('pkl_success', 'Periode PKL dihapus.');
    }

    public function resetPeriodeForm(): void
    {
        $this->reset(['editPeriodeId', 'periodeNama', 'periodeMulai', 'periodeSelesai']);
        $this->bobotDudi = 60;
        $this->bobotSidang = 40;
        $this->periodeKkm = 75;
        $this->periodeActive = true;
    }

    // --- TP ---
    public function seedDefaultTps(bool $allJurusans = false): void
    {
        $this->authorizeKelola();
        $semester = Semester::findOrFail($this->selectedSemesterId);
        $count = app(PklScoreService::class)->seedDefaultTps($semester, $allJurusans ? null : $this->selectedJurusanId);
        session()->flash('pkl_success', $count > 0 ? "{$count} TP standar Kemendikdasmen berhasil ditambahkan." : 'Semua TP standar sudah lengkap.');
    }

    public function saveTp(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'selectedSemesterId' => 'required|exists:semesters,id',
            'selectedJurusanId' => 'required|exists:jurusans,id',
            'tpElemen' => 'required|in:' . implode(',', array_keys(PklTp::ELEMEN_LABELS)),
            'tpKode' => 'required|string|max:20',
            'tpDeskripsi' => 'required|string|max:1000',
            'tpUrutan' => 'required|integer|min:1|max:20',
        ]);

        PklTp::updateOrCreate(
            ['id' => $this->editTpId],
            [
                'semester_id' => $this->selectedSemesterId,
                'jurusan_id' => $this->selectedJurusanId,
                'elemen' => $this->tpElemen,
                'kode' => trim($this->tpKode),
                'deskripsi' => trim($this->tpDeskripsi),
                'urutan' => $this->tpUrutan,
                'is_active' => true,
            ]
        );

        $this->resetTpForm();
        session()->flash('pkl_success', 'Tujuan Pembelajaran PKL berhasil disimpan.');
    }

    public function editTp(int $id): void
    {
        $tp = PklTp::findOrFail($id);
        $this->editTpId = $tp->id;
        $this->selectedSemesterId = $tp->semester_id;
        $this->selectedJurusanId = $tp->jurusan_id;
        $this->tpElemen = $tp->elemen;
        $this->tpKode = $tp->kode;
        $this->tpDeskripsi = $tp->deskripsi;
        $this->tpUrutan = (int) $tp->urutan;
    }

    public function deleteTp(int $id): void
    {
        $this->authorizeKelola();
        PklTp::where('id', $id)->delete();
        session()->flash('pkl_success', 'Tujuan Pembelajaran PKL dihapus.');
    }

    public function resetTpForm(): void
    {
        $this->reset(['editTpId', 'tpDeskripsi']);
        $this->tpElemen = 'soft_skills';
        $this->tpKode = 'TP 1';
        $this->tpUrutan = 1;
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $semesters = Semester::with('tahunAjaran')->orderByDesc('id')->get();
        $jurusans = Jurusan::orderBy('id')->get();

        $periodes = $this->selectedSemesterId
            ? PklPeriode::withCount('penempatans')->where('semester_id', $this->selectedSemesterId)->orderByDesc('id')->get()
            : collect();

        $tps = ($this->selectedSemesterId && $this->selectedJurusanId)
            ? PklTp::where('semester_id', $this->selectedSemesterId)
                ->where('jurusan_id', $this->selectedJurusanId)
                ->orderBy('urutan')
                ->get()
            : collect();

        return view('pkl::livewire.pkl-master-index', [
            'semesters' => $semesters,
            'jurusans' => $jurusans,
            'periodes' => $periodes,
            'tps' => $tps,
            'canKelola' => auth()->user()?->can('pkl.kelola') ?? false,
            'elemenLabels' => PklTp::ELEMEN_LABELS,
        ]);
    }
}
