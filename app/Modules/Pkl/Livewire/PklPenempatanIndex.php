<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklPeriode;
use App\Modules\Pkl\Services\PklExcelService;
use App\Modules\Pkl\Services\PklScoreService;
use Illuminate\Support\Facades\DB;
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
    public ?int $selectedJurusanId = null;

    public string $search = '';

    // Modal Daftar Siswa XII Belum Ditempatkan per Jurusan
    public bool $showUnplacedModal = false;
    public ?int $unplacedJurusanId = null;
    public array $unplacedSelectedIds = [];

    // Modal Penempatan Terpadu (Individual / Massal / Edit + DU/DI Baru)
    public bool $showAssignModal = false;
    public ?int $editPenempatanId = null;
    public array $formSiswaIds = [];
    public string $assignStudentSearch = '';
    public ?int $assignJurusanFilter = null;
    public bool $showAlreadyPlacedInModal = false;
    public ?int $formPeriodeId = null;
    public ?int $formDudiId = null;
    public bool $creatingNewDudi = false;
    public string $newDudiNama = '';
    public string $newDudiKota = '';
    public string $newDudiAlamat = '';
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
    }

    private function authorizeKelola(): void
    {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses mengelola penempatan PKL.');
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

    private function prefillFromDudi(int $dudiId, bool $onlyEmpty = false): void
    {
        if (! $this->selectedSemesterId) {
            return;
        }

        $latest = PklPenempatan::where('semester_id', $this->selectedSemesterId)
            ->where('pkl_dudi_id', $dudiId)
            ->orderByDesc('id')
            ->first();

        if (! $latest) {
            return;
        }

        if (! $onlyEmpty || ! $this->formPeriodeId) {
            $this->formPeriodeId = $latest->pkl_periode_id ?: $this->formPeriodeId;
        }
        if (! $onlyEmpty || ! $this->formTglMulai) {
            $this->formTglMulai = $latest->tanggal_mulai?->format('Y-m-d') ?: $this->formTglMulai;
        }
        if (! $onlyEmpty || ! $this->formTglSelesai) {
            $this->formTglSelesai = $latest->tanggal_selesai?->format('Y-m-d') ?: $this->formTglSelesai;
        }
        if (! $onlyEmpty || $this->formDurasiBulan === null) {
            $this->formDurasiBulan = $latest->durasi_bulan !== null ? (float) $latest->durasi_bulan : $this->formDurasiBulan;
        }
        if (! $onlyEmpty || trim($this->formInstrukturNama) === '') {
            $this->formInstrukturNama = (string) ($latest->instruktur_nama ?? '');
        }
        if (! $onlyEmpty || trim($this->formInstrukturJabatan) === '') {
            $this->formInstrukturJabatan = (string) ($latest->instruktur_jabatan ?? '');
        }
        if (! $onlyEmpty || (! $this->formPembimbingId && trim($this->formPembimbingManual) === '')) {
            $this->formPembimbingId = $latest->pembimbing_pegawai_id;
            $this->formPembimbingManual = (string) ($latest->pembimbing_nama_manual ?? '');
        }
    }

    // --- MODAL SISWA BELUM DITEMPATKAN ---
    public function openUnplacedModal(int $jurusanId): void
    {
        $this->unplacedJurusanId = $jurusanId;
        $this->unplacedSelectedIds = [];
        $this->showUnplacedModal = true;
    }

    public function closeUnplacedModal(): void
    {
        $this->showUnplacedModal = false;
        $this->unplacedJurusanId = null;
        $this->unplacedSelectedIds = [];
    }

    public function selectAllUnplacedInModal(): void
    {
        if (! $this->unplacedJurusanId) {
            return;
        }
        $this->unplacedSelectedIds = $this->getActiveXiiUnplacedIdsForJurusan($this->unplacedJurusanId);
    }

    public function clearUnplacedSelection(): void
    {
        $this->unplacedSelectedIds = [];
    }

    private function getActiveXiiUnplacedIdsForJurusan(int $jurusanId): array
    {
        $selectedSemester = Semester::find($this->selectedSemesterId);
        $taId = $selectedSemester?->tahun_ajaran_id ?? AcademicContext::currentTahunAjaran()?->id;

        $placedIds = $this->selectedSemesterId
            ? PklPenempatan::where('semester_id', $this->selectedSemesterId)->pluck('siswa_id')->unique()->all()
            : [];

        return Siswa::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
            ->whereHas('rombel', fn ($q) => $q->where('tingkat', 'XII')
                ->where('jurusan_id', $jurusanId)
                ->when($taId, fn ($r) => $r->where('tahun_ajaran_id', $taId)))
            ->when(! empty($placedIds), fn ($q) => $q->whereNotIn('id', $placedIds))
            ->orderBy('nama')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    public function openAssignFromUnplaced(?int $singleSiswaId = null): void
    {
        $this->authorizeKelola();
        $ids = $singleSiswaId
            ? [$singleSiswaId]
            : array_values(array_unique(array_filter(array_map('intval', $this->unplacedSelectedIds))));

        if (empty($ids)) {
            session()->flash('pkl_error', 'Pilih minimal 1 siswa terlebih dahulu.');
            return;
        }

        $jurusanFilter = $this->unplacedJurusanId;
        $this->closeUnplacedModal();
        $this->resetAssignForm();
        $this->fillDefaultsFromPeriode();
        $this->formSiswaIds = array_map('strval', $ids);
        $this->assignJurusanFilter = $jurusanFilter;
        $this->showAssignModal = true;
    }

    // --- MODAL PENEMPATAN TERPADU ---
    public function openAssignModal(): void
    {
        $this->authorizeKelola();
        $this->resetAssignForm();
        $this->fillDefaultsFromPeriode();
        $this->assignJurusanFilter = $this->selectedJurusanId;
        $this->showAssignModal = true;
    }

    public function openAssignForDudi(int $dudiId): void
    {
        $this->authorizeKelola();
        $this->resetAssignForm();
        $this->fillDefaultsFromPeriode();
        $this->formDudiId = $dudiId;
        $this->prefillFromDudi($dudiId);
        $this->assignJurusanFilter = $this->selectedJurusanId;
        $this->showAssignModal = true;
    }

    public function updatedFormDudiId($value): void
    {
        if (! $this->editPenempatanId && $value) {
            $this->prefillFromDudi((int) $value, onlyEmpty: true);
        }
    }

    public function openEditPenempatan(int $penempatanId): void
    {
        $this->authorizeKelola();
        $this->resetAssignForm();
        $p = PklPenempatan::findOrFail($penempatanId);
        $this->editPenempatanId = $p->id;
        $this->formSiswaIds = [(string) $p->siswa_id];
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

    public function toggleCreateNewDudi(): void
    {
        $this->creatingNewDudi = ! $this->creatingNewDudi;
        $this->resetValidation(['formDudiId', 'newDudiNama', 'newDudiKota', 'newDudiAlamat']);
        if ($this->creatingNewDudi) {
            $this->formDudiId = null;
        } else {
            $this->reset(['newDudiNama', 'newDudiKota', 'newDudiAlamat']);
        }
    }

    public function selectAllVisibleModalStudents(array $ids): void
    {
        $merged = array_merge($this->formSiswaIds, array_map('strval', $ids));
        $this->formSiswaIds = array_values(array_unique(array_filter($merged, fn ($v) => $v !== '')));
    }

    public function clearModalStudentSelection(): void
    {
        $this->formSiswaIds = [];
    }

    public function savePenempatan(): void
    {
        $this->authorizeKelola();

        $rules = [
            'selectedSemesterId' => 'required|exists:semesters,id',
            'formTglMulai' => 'nullable|date',
            'formTglSelesai' => 'nullable|date|after_or_equal:formTglMulai',
            'formDurasiBulan' => 'nullable|numeric|min:0.5|max:24',
            'formInstrukturNama' => 'nullable|string|max:150',
            'formInstrukturJabatan' => 'nullable|string|max:150',
        ];

        if ($this->creatingNewDudi) {
            $rules['newDudiNama'] = 'required|string|max:200';
            $rules['newDudiKota'] = 'nullable|string|max:120';
            $rules['newDudiAlamat'] = 'nullable|string|max:500';
        } else {
            $rules['formDudiId'] = 'required|exists:pkl_dudis,id';
        }

        if (! $this->editPenempatanId) {
            $rules['formSiswaIds'] = 'required|array|min:1';
            $rules['formSiswaIds.*'] = 'integer|exists:siswas,id';
        }

        $this->validate($rules);

        $semester = Semester::findOrFail($this->selectedSemesterId);
        $scoreService = app(PklScoreService::class);

        if ($this->editPenempatanId && ! $this->creatingNewDudi) {
            $current = PklPenempatan::findOrFail($this->editPenempatanId);
            $duplicate = PklPenempatan::where('siswa_id', $current->siswa_id)
                ->where('semester_id', $semester->id)
                ->where('pkl_dudi_id', $this->formDudiId)
                ->where('id', '!=', $current->id)
                ->exists();
            if ($duplicate) {
                $this->addError('formDudiId', 'Siswa ini sudah terdaftar di Mitra DU/DI tersebut.');
                return;
            }
        }

        $savedMessage = DB::transaction(function () use ($semester, $scoreService): string {
            if ($this->creatingNewDudi) {
                $dudi = PklDudi::firstOrCreate(
                    ['nama' => trim($this->newDudiNama)],
                    [
                        'kota' => trim($this->newDudiKota) ?: null,
                        'alamat' => trim($this->newDudiAlamat) ?: null,
                        'is_active' => true,
                    ]
                );
                $dudiId = $dudi->id;
            } else {
                $dudiId = (int) $this->formDudiId;
            }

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

            if ($this->editPenempatanId) {
                $p = PklPenempatan::findOrFail($this->editPenempatanId);
                $p->update(array_merge($payload, ['pkl_dudi_id' => $dudiId]));
                $scoreService->recalculatePenempatan($p);

                return 'Penempatan PKL berhasil diperbarui.';
            }

            $siswaIds = array_values(array_unique(array_filter(array_map('intval', $this->formSiswaIds))));
            foreach ($siswaIds as $sid) {
                $p = PklPenempatan::updateOrCreate(
                    [
                        'siswa_id' => $sid,
                        'semester_id' => $semester->id,
                        'pkl_dudi_id' => $dudiId,
                    ],
                    $payload
                );
                $scoreService->recalculatePenempatan($p);
            }

            $count = count($siswaIds);
            return "Penempatan PKL berhasil disimpan untuk {$count} siswa.";
        });

        session()->flash('pkl_success', $savedMessage);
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
        $this->resetValidation();
        $this->reset([
            'editPenempatanId', 'formSiswaIds', 'assignStudentSearch', 'assignJurusanFilter',
            'showAlreadyPlacedInModal', 'formPeriodeId', 'formDudiId',
            'creatingNewDudi', 'newDudiNama', 'newDudiKota', 'newDudiAlamat',
            'formPembimbingId', 'formPembimbingManual', 'formInstrukturNama',
            'formInstrukturJabatan', 'formTglMulai', 'formTglSelesai', 'formDurasiBulan',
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
        $semesters = Semester::with('tahunAjaran')->orderByDesc('id')->get();
        $selectedSemester = $semesters->firstWhere('id', $this->selectedSemesterId);
        $taId = $selectedSemester?->tahun_ajaran_id ?? AcademicContext::currentTahunAjaran()?->id;

        $jurusans = Jurusan::where('is_active', true)->orderBy('id')->get();

        $allXiiSiswas = Siswa::with(['rombel.jurusan', 'rayon'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
            ->whereHas('rombel', fn ($q) => $q->where('tingkat', 'XII')
                ->when($taId, fn ($r) => $r->where('tahun_ajaran_id', $taId)))
            ->orderBy('nama')
            ->get();

        $placedSiswaIds = $this->selectedSemesterId
            ? PklPenempatan::where('semester_id', $this->selectedSemesterId)
                ->pluck('siswa_id')
                ->unique()
                ->flip()
            : collect();

        $jurusanCards = $jurusans->map(function ($j) use ($allXiiSiswas, $placedSiswaIds) {
            $inJur = $allXiiSiswas->filter(fn ($s) => (int) ($s->rombel?->jurusan_id) === (int) $j->id)->values();
            $unplaced = $inJur->filter(fn ($s) => ! $placedSiswaIds->has($s->id))->values();

            return [
                'jurusan' => $j,
                'total_xii' => $inJur->count(),
                'placed_count' => $inJur->count() - $unplaced->count(),
                'unplaced_count' => $unplaced->count(),
                'unplaced_students' => $unplaced,
            ];
        });

        $activeUnplacedCard = $this->unplacedJurusanId
            ? $jurusanCards->first(fn ($c) => (int) $c['jurusan']->id === (int) $this->unplacedJurusanId)
            : null;

        $filteredPlacements = $this->selectedSemesterId
            ? app(PklExcelService::class)->getFilteredPlacements((int) $this->selectedSemesterId, $this->selectedJurusanId, $this->search)
            : collect();
        $groupedByDudi = $filteredPlacements->groupBy('pkl_dudi_id');

        $modalCandidateStudents = collect();
        $editStudentName = null;
        if ($this->showAssignModal) {
            if ($this->editPenempatanId) {
                $editStudentName = Siswa::find((int) ($this->formSiswaIds[0] ?? 0))?->nama;
            } else {
                $selectedSet = array_map('strval', $this->formSiswaIds);
                $searchLower = mb_strtolower(trim($this->assignStudentSearch));

                $modalCandidateStudents = $allXiiSiswas->filter(function ($s) use ($placedSiswaIds, $selectedSet, $searchLower) {
                    if (in_array((string) $s->id, $selectedSet, true)) {
                        return true;
                    }
                    if (! $this->showAlreadyPlacedInModal && $placedSiswaIds->has($s->id)) {
                        return false;
                    }
                    if ($this->assignJurusanFilter && (int) ($s->rombel?->jurusan_id) !== (int) $this->assignJurusanFilter) {
                        return false;
                    }
                    if ($searchLower !== '') {
                        $haystack = mb_strtolower(($s->nama ?? '') . ' ' . ($s->nisn ?? '') . ' ' . ($s->nipd ?? '') . ' ' . ($s->rombel?->nama ?? ''));
                        if (! str_contains($haystack, $searchLower)) {
                            return false;
                        }
                    }

                    return true;
                })->values();
            }
        }

        return view('pkl::livewire.pkl-penempatan-index', [
            'semesters' => $semesters,
            'jurusans' => $jurusans,
            'jurusanCards' => $jurusanCards,
            'activeUnplacedCard' => $activeUnplacedCard,
            'filteredPlacements' => $filteredPlacements,
            'groupedByDudi' => $groupedByDudi,
            'placedSiswaIds' => $placedSiswaIds,
            'modalCandidateStudents' => $modalCandidateStudents,
            'editStudentName' => $editStudentName,
            'periodes' => PklPeriode::where('semester_id', $this->selectedSemesterId)->orderByDesc('id')->get(),
            'dudis' => PklDudi::with('jurusans')->where('is_active', true)->orderBy('nama')->get(),
            'pegawais' => Pegawai::where('is_active', true)->orderBy('nama_lengkap')->get(),
            'canKelola' => auth()->user()?->can('pkl.kelola') ?? false,
        ]);
    }
}
