<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Services\PklExcelService;
use App\Modules\Pkl\Services\PklScoreService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class PklPenempatanIndex extends Component
{
    use WithFileUploads;

    #[Url]
    public ?int $selectedSemesterId = null;

    #[Url]
    public ?int $selectedRombelId = null;

    public string $search = '';
    public array $selectedSiswaIds = [];

    // Modal Penempatan (individual atau massal)
    public bool $showAssignModal = false;
    public ?int $editPenempatanId = null;
    public ?int $assignSiswaId = null;
    public bool $isBulkAssign = false;
    public ?int $formPeriodeId = null;
    public ?int $formDudiId = null;
    public ?int $formPembimbingId = null;
    public string $formPembimbingManual = '';
    public string $formInstrukturNama = '';
    public string $formInstrukturJabatan = '';
    public ?string $formTglMulai = null;
    public ?string $formTglSelesai = null;
    public ?float $formDurasiBulan = null;

    // Modal Impor Excel/CSV
    public bool $showImportModal = false;
    public $importFile = null;
    public array $importPreview = [];
    public int $importValidCount = 0;
    public int $importErrorCount = 0;

    public function mount(): void
    {
        $sem = AcademicContext::currentSemester() ?? Semester::orderByDesc('id')->first();
        $this->selectedSemesterId ??= $sem?->id;

        if (! $this->selectedRombelId) {
            $activeTa = AcademicContext::currentTahunAjaran();
            $this->selectedRombelId = Rombel::query()
                ->when($activeTa, fn ($q) => $q->where('tahun_ajaran_id', $activeTa->id))
                ->orderByRaw("CASE WHEN tingkat = 'XII' THEN 0 ELSE 1 END")
                ->orderBy('nama')
                ->value('id');
        }
    }

    private function authorizeKelola(): void
    {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses mengelola penempatan PKL.');
    }

    public function openCreateForSiswa(int $siswaId): void
    {
        $this->authorizeKelola();
        $this->resetAssignForm();
        $this->assignSiswaId = $siswaId;
        $this->fillDefaultsFromPeriode();
        $this->showAssignModal = true;
    }

    public function openEditPenempatan(int $penempatanId): void
    {
        $this->authorizeKelola();
        $p = PklPenempatan::findOrFail($penempatanId);
        $this->editPenempatanId = $p->id;
        $this->assignSiswaId = $p->siswa_id;
        $this->isBulkAssign = false;
        $this->formPeriodeId = $p->pkl_periode_id;
        $this->formDudiId = $p->pkl_dudi_id;
        $this->formPembimbingId = $p->pembimbing_pegawai_id;
        $this->formPembimbingManual = (string) ($p->pembimbing_nama_manual ?? '');
        $this->formInstrukturNama = (string) ($p->instruktur_nama ?? '');
        $this->formInstrukturJabatan = (string) ($p->instruktur_jabatan ?? '');
        $this->formTglMulai = $p->tanggal_mulai?->format('Y-m-d');
        $this->formTglSelesai = $p->tanggal_selesai?->format('Y-m-d');
        $this->formDurasiBulan = $p->durasi_bulan !== null ? (float) $p->durasi_bulan : null;
        $this->showAssignModal = true;
    }

    public function openBulkAssign(): void
    {
        $this->authorizeKelola();
        if (empty($this->selectedSiswaIds)) {
            session()->flash('pkl_error', 'Pilih minimal 1 siswa terlebih dahulu untuk penempatan massal.');
            return;
        }
        $this->resetAssignForm();
        $this->isBulkAssign = true;
        $this->fillDefaultsFromPeriode();
        $this->showAssignModal = true;
    }

    private function fillDefaultsFromPeriode(): void
    {
        $semester = Semester::find($this->selectedSemesterId);
        if (! $semester) {
            return;
        }
        $periode = app(PklScoreService::class)->ensureDefaultPeriode($semester);
        $this->formPeriodeId = $periode->id;
        $this->formTglMulai = $periode->tanggal_mulai_default?->format('Y-m-d');
        $this->formTglSelesai = $periode->tanggal_selesai_default?->format('Y-m-d');
    }

    public function savePenempatan(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'selectedSemesterId' => 'required|exists:semesters,id',
            'formDudiId' => 'required|exists:pkl_dudis,id',
            'formTglMulai' => 'nullable|date',
            'formTglSelesai' => 'nullable|date|after_or_equal:formTglMulai',
            'formDurasiBulan' => 'nullable|numeric|min:0.5|max:24',
            'formInstrukturNama' => 'nullable|string|max:150',
            'formInstrukturJabatan' => 'nullable|string|max:150',
        ]);

        $semester = Semester::findOrFail($this->selectedSemesterId);
        $scoreService = app(PklScoreService::class);
        $periodeId = $this->formPeriodeId ?: $scoreService->ensureDefaultPeriode($semester)->id;

        $payload = [
            'pkl_periode_id' => $periodeId,
            'pembimbing_pegawai_id' => $this->formPembimbingId ?: null,
            'pembimbing_nama_manual' => $this->formPembimbingId ? null : (trim($this->formPembimbingManual) ?: null),
            'instruktur_nama' => trim($this->formInstrukturNama) ?: null,
            'instruktur_jabatan' => trim($this->formInstrukturJabatan) ?: null,
            'tanggal_mulai' => $this->formTglMulai ?: null,
            'tanggal_selesai' => $this->formTglSelesai ?: null,
            'durasi_bulan' => $this->formDurasiBulan ?: null,
            'status' => 'aktif',
        ];

        if ($this->isBulkAssign) {
            foreach ($this->selectedSiswaIds as $sid) {
                $p = PklPenempatan::updateOrCreate(
                    [
                        'siswa_id' => (int) $sid,
                        'semester_id' => $semester->id,
                        'pkl_dudi_id' => $this->formDudiId,
                    ],
                    $payload
                );
                $scoreService->recalculatePenempatan($p);
            }
            $count = count($this->selectedSiswaIds);
            $this->selectedSiswaIds = [];
            session()->flash('pkl_success', "Penempatan PKL berhasil disimpan untuk {$count} siswa.");
        } elseif ($this->editPenempatanId) {
            $p = PklPenempatan::findOrFail($this->editPenempatanId);
            $p->update(array_merge($payload, ['pkl_dudi_id' => $this->formDudiId]));
            $scoreService->recalculatePenempatan($p);
            session()->flash('pkl_success', 'Penempatan PKL berhasil diperbarui.');
        } else {
            $p = PklPenempatan::updateOrCreate(
                [
                    'siswa_id' => $this->assignSiswaId,
                    'semester_id' => $semester->id,
                    'pkl_dudi_id' => $this->formDudiId,
                ],
                $payload
            );
            $scoreService->recalculatePenempatan($p);
            session()->flash('pkl_success', 'Penempatan PKL berhasil ditambahkan.');
        }

        $this->showAssignModal = false;
        $this->resetAssignForm();
    }

    public function deletePenempatan(int $id): void
    {
        $this->authorizeKelola();
        PklPenempatan::where('id', $id)->delete();
        session()->flash('pkl_success', 'Penempatan PKL dihapus.');
    }

    public function resetAssignForm(): void
    {
        $this->reset([
            'editPenempatanId', 'assignSiswaId', 'isBulkAssign', 'formPeriodeId',
            'formDudiId', 'formPembimbingId', 'formPembimbingManual',
            'formInstrukturNama', 'formInstrukturJabatan', 'formTglMulai',
            'formTglSelesai', 'formDurasiBulan',
        ]);
    }

    // --- IMPOR EXCEL/CSV ---
    public function openImportModal(): void
    {
        $this->authorizeKelola();
        $this->reset(['importFile', 'importPreview', 'importValidCount', 'importErrorCount']);
        $this->showImportModal = true;
    }

    public function previewExcel(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        $semester = Semester::findOrFail($this->selectedSemesterId);
        $res = app(PklExcelService::class)->previewImport($this->importFile->getRealPath(), $semester);
        $this->importPreview = $res['rows'];
        $this->importValidCount = $res['valid_count'];
        $this->importErrorCount = $res['error_count'];
    }

    public function commitExcel(): void
    {
        $this->authorizeKelola();
        if (empty($this->importPreview) || $this->importValidCount === 0) {
            return;
        }
        $semester = Semester::findOrFail($this->selectedSemesterId);
        $res = app(PklExcelService::class)->commitImport($this->importPreview, $semester);
        $this->showImportModal = false;
        $this->reset(['importFile', 'importPreview', 'importValidCount', 'importErrorCount']);
        session()->flash('pkl_success', "Impor selesai: {$res['imported']} data disimpan, {$res['skipped']} dilewati.");
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        $semesters = Semester::with('tahunAjaran')->orderByDesc('id')->get();
        $rombels = Rombel::query()
            ->when($activeTa, fn ($q) => $q->where('tahun_ajaran_id', $activeTa->id))
            ->orderByRaw("CASE WHEN tingkat = 'XII' THEN 0 ELSE 1 END")
            ->orderBy('nama')
            ->get();

        $siswas = $this->selectedRombelId
            ? Siswa::with(['rombel.jurusan'])
                ->inRombel($this->selectedRombelId)
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
                ->when(trim($this->search) !== '', function ($q) {
                    $t = '%' . trim($this->search) . '%';
                    $q->where(fn ($s) => $s->where('nama', 'like', $t)->orWhere('nisn', 'like', $t)->orWhere('nipd', 'like', $t));
                })
                ->orderBy('nama')
                ->get()
            : collect();

        $placements = ($this->selectedSemesterId && $siswas->isNotEmpty())
            ? PklPenempatan::with(['dudi', 'pembimbing', 'nilaiAkhir'])
                ->where('semester_id', $this->selectedSemesterId)
                ->whereIn('siswa_id', $siswas->pluck('id'))
                ->get()
                ->groupBy('siswa_id')
            : collect();

        return view('pkl::livewire.pkl-penempatan-index', [
            'semesters' => $semesters,
            'rombels' => $rombels,
            'siswas' => $siswas,
            'placements' => $placements,
            'periodes' => PklPeriode::where('semester_id', $this->selectedSemesterId)->orderByDesc('id')->get(),
            'dudis' => PklDudi::where('is_active', true)->orderBy('nama')->get(),
            'pegawais' => Pegawai::where('is_active', true)->orderBy('nama_lengkap')->get(),
            'canKelola' => auth()->user()?->can('pkl.kelola') ?? false,
        ]);
    }
}
