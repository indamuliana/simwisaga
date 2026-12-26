<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Services\PklScoreService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class PklMasterIndex extends Component
{
    #[Url]
    public string $activeTab = 'periode'; // 'periode' | 'dudi' | 'tp'

    #[Url]
    public ?int $selectedSemesterId = null;

    #[Url]
    public ?int $selectedJurusanId = null;

    public string $searchDudi = '';

    // Form Periode
    public ?int $editPeriodeId = null;
    public string $periodeNama = '';
    public ?string $periodeMulai = null;
    public ?string $periodeSelesai = null;
    public int $bobotDudi = 60;
    public int $bobotSidang = 40;
    public float $periodeKkm = 75;
    public bool $periodeActive = true;

    // Form DU/DI
    public ?int $editDudiId = null;
    public string $dudiNama = '';
    public string $dudiBidang = '';
    public string $dudiKota = '';
    public string $dudiAlamat = '';
    public string $dudiPimpinan = '';
    public string $dudiKontakNama = '';
    public string $dudiKontakTelp = '';

    // Form TP
    public ?int $editTpId = null;
    public string $tpElemen = 'soft_skills';
    public string $tpKode = 'TP 1';
    public string $tpDeskripsi = '';
    public int $tpUrutan = 1;

    public function mount(): void
    {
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

    // --- DU/DI ---
    public function saveDudi(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'dudiNama' => 'required|string|max:190',
            'dudiBidang' => 'nullable|string|max:150',
            'dudiKota' => 'nullable|string|max:100',
            'dudiAlamat' => 'nullable|string|max:500',
            'dudiPimpinan' => 'nullable|string|max:150',
            'dudiKontakNama' => 'nullable|string|max:150',
            'dudiKontakTelp' => 'nullable|string|max:50',
        ]);

        PklDudi::updateOrCreate(
            ['id' => $this->editDudiId],
            [
                'nama' => trim($this->dudiNama),
                'bidang_usaha' => trim($this->dudiBidang) ?: null,
                'kota' => trim($this->dudiKota) ?: null,
                'alamat' => trim($this->dudiAlamat) ?: null,
                'pimpinan_nama' => trim($this->dudiPimpinan) ?: null,
                'kontak_nama' => trim($this->dudiKontakNama) ?: null,
                'kontak_telepon' => trim($this->dudiKontakTelp) ?: null,
                'is_active' => true,
            ]
        );

        $this->resetDudiForm();
        session()->flash('pkl_success', 'Data Mitra DU/DI berhasil disimpan.');
    }

    public function editDudi(int $id): void
    {
        $d = PklDudi::findOrFail($id);
        $this->editDudiId = $d->id;
        $this->dudiNama = $d->nama;
        $this->dudiBidang = (string) ($d->bidang_usaha ?? '');
        $this->dudiKota = (string) ($d->kota ?? '');
        $this->dudiAlamat = (string) ($d->alamat ?? '');
        $this->dudiPimpinan = (string) ($d->pimpinan_nama ?? '');
        $this->dudiKontakNama = (string) ($d->kontak_nama ?? '');
        $this->dudiKontakTelp = (string) ($d->kontak_telepon ?? '');
    }

    public function deleteDudi(int $id): void
    {
        $this->authorizeKelola();
        $dudi = PklDudi::withCount('penempatans')->findOrFail($id);
        if ($dudi->penempatans_count > 0) {
            session()->flash('pkl_error', 'Mitra DU/DI tidak dapat dihapus karena masih memiliki penempatan siswa.');
            return;
        }
        $dudi->delete();
        session()->flash('pkl_success', 'Mitra DU/DI berhasil dihapus.');
    }

    public function resetDudiForm(): void
    {
        $this->reset(['editDudiId', 'dudiNama', 'dudiBidang', 'dudiKota', 'dudiAlamat', 'dudiPimpinan', 'dudiKontakNama', 'dudiKontakTelp']);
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

        $dudis = PklDudi::with(['penempatans.siswa.rombel.jurusan'])
            ->withCount('penempatans')
            ->when(trim($this->searchDudi) !== '', function ($q) {
                $t = '%' . trim($this->searchDudi) . '%';
                $q->where(fn ($sub) => $sub->where('nama', 'like', $t)->orWhere('kota', 'like', $t)->orWhere('bidang_usaha', 'like', $t));
            })
            ->orderBy('nama')
            ->get();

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
            'dudis' => $dudis,
            'tps' => $tps,
            'canKelola' => auth()->user()?->can('pkl.kelola') ?? false,
            'elemenLabels' => PklTp::ELEMEN_LABELS,
        ]);
    }
}
