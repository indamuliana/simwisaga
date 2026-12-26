<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Pkl\Models\NilaiPklAkhir;
use App\Modules\Pkl\Models\NilaiPklSidang;
use App\Modules\Pkl\Models\NilaiPklTp;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Services\PklScoreService;
use App\Modules\Pkl\Support\PklRubricDefinition;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class PklPenilaianIndex extends Component
{
    #[Url]
    public ?int $selectedSemesterId = null;

    #[Url]
    public ?int $selectedRombelId = null;

    public string $search = '';

    // Modal Input Nilai
    public bool $showGradeModal = false;
    public string $gradeTab = 'dudi'; // 'dudi' | 'sidang'
    public ?int $activePenempatanId = null;
    public string $activeSiswaNama = '';
    public string $activeDudiNama = '';
    public int $activeBobotDudi = 60;
    public int $activeBobotSidang = 40;

    // Form DUDI
    public array $tpRows = []; // [['tp_id', 'kode', 'tp_text', 'skor', 'deskripsi']]
    public int $formSakit = 0;
    public int $formIzin = 0;
    public int $formAlpa = 0;
    public string $formCatatanInstruktur = '';
    public string $formDeskripsiManual = '';

    // Form Sidang (14 aspek skala 1-4)
    public ?int $penguji1Id = null;
    public string $penguji1Nama = '';
    public ?int $penguji2Id = null;
    public string $penguji2Nama = '';
    public ?string $tanggalSidang = null;
    public string $catatanSidang = '';
    public array $rubricScores = [];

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

    private function authorizeNilai(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('pkl.nilai') || $user->can('pkl.kelola')), 403, 'Anda tidak memiliki hak akses menginput nilai PKL.');
    }

    public function openGradeModal(int $penempatanId, string $tab = 'dudi'): void
    {
        $this->authorizeNilai();
        $p = PklPenempatan::with(['siswa.rombel.jurusan', 'dudi', 'periode', 'semester', 'nilaiTps', 'nilaiSidang', 'nilaiAkhir'])
            ->findOrFail($penempatanId);

        $scoreService = app(PklScoreService::class);
        if ($p->semester && $p->siswa?->rombel?->jurusan_id) {
            $scoreService->seedDefaultTps($p->semester, $p->siswa->rombel->jurusan_id);
        }

        $tps = PklTp::where('semester_id', $p->semester_id)
            ->where('jurusan_id', $p->siswa?->rombel?->jurusan_id)
            ->where('is_active', true)
            ->orderBy('urutan')
            ->get();

        $existingMap = $p->nilaiTps->keyBy('pkl_tp_id');
        $this->tpRows = [];
        foreach ($tps as $tp) {
            $ex = $existingMap->get($tp->id);
            $this->tpRows[] = [
                'tp_id' => $tp->id,
                'kode' => $tp->kode,
                'elemen_label' => $tp->elemen_label,
                'tp_text' => $tp->deskripsi,
                'skor' => $ex?->skor !== null ? (float) $ex->skor : null,
                'deskripsi' => (string) ($ex?->deskripsi ?? ''),
            ];
        }

        $this->activePenempatanId = $p->id;
        $this->activeSiswaNama = (string) ($p->siswa?->nama ?? '-');
        $this->activeDudiNama = (string) ($p->dudi?->nama ?? '-');
        $this->activeBobotDudi = (int) ($p->periode?->bobot_dudi ?? 60);
        $this->activeBobotSidang = (int) ($p->periode?->bobot_sidang ?? 40);
        $this->formSakit = (int) $p->sakit;
        $this->formIzin = (int) $p->izin;
        $this->formAlpa = (int) $p->alpa;
        $this->formCatatanInstruktur = (string) ($p->catatan_instruktur ?? '');
        $this->formDeskripsiManual = (string) ($p->nilaiAkhir?->deskripsi_manual ?? '');

        $sidang = $p->nilaiSidang;
        $this->penguji1Id = $sidang?->penguji_1_pegawai_id;
        $this->penguji1Nama = (string) ($sidang?->penguji_1_nama ?? '');
        $this->penguji2Id = $sidang?->penguji_2_pegawai_id;
        $this->penguji2Nama = (string) ($sidang?->penguji_2_nama ?? '');
        $this->tanggalSidang = $sidang?->tanggal_sidang?->format('Y-m-d');
        $this->catatanSidang = (string) ($sidang?->catatan_sidang ?? '');

        $this->rubricScores = [];
        foreach (PklRubricDefinition::allAspectFields() as $field) {
            $this->rubricScores[$field] = $sidang?->{$field} !== null ? (float) $sidang->{$field} : null;
        }

        $this->gradeTab = $tab;
        $this->showGradeModal = true;
    }

    public function saveGrades(): void
    {
        $this->authorizeNilai();
        if (! $this->activePenempatanId) {
            return;
        }

        $this->validate([
            'tpRows.*.skor' => 'nullable|numeric|min:0|max:100',
            'rubricScores.*' => 'nullable|numeric|min:0|max:100',
            'formSakit' => 'required|integer|min:0|max:365',
            'formIzin' => 'required|integer|min:0|max:365',
            'formAlpa' => 'required|integer|min:0|max:365',
            'tanggalSidang' => 'nullable|date',
        ]);

        $p = PklPenempatan::findOrFail($this->activePenempatanId);
        $p->update([
            'sakit' => $this->formSakit,
            'izin' => $this->formIzin,
            'alpa' => $this->formAlpa,
            'catatan_instruktur' => trim($this->formCatatanInstruktur) ?: null,
        ]);

        foreach ($this->tpRows as $row) {
            $skor = ($row['skor'] === '' || $row['skor'] === null) ? null : round((float) $row['skor'], 2);
            NilaiPklTp::updateOrCreate(
                [
                    'pkl_penempatan_id' => $p->id,
                    'pkl_tp_id' => $row['tp_id'],
                ],
                [
                    'skor' => $skor,
                    'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) ?: null,
                ]
            );
        }

        $scoreService = app(PklScoreService::class);
        $sidangClean = [];
        foreach (PklRubricDefinition::allAspectFields() as $field) {
            $val = $this->rubricScores[$field] ?? null;
            $sidangClean[$field] = ($val !== null && $val !== '' && is_numeric($val) && (float) $val >= 0 && (float) $val <= 100)
                ? round((float) $val, 2)
                : null;
        }

        $hasAnySidang = ! empty(array_filter($sidangClean)) || $this->penguji1Id || trim($this->penguji1Nama) !== '' || $this->tanggalSidang;
        if ($hasAnySidang) {
            $calc = $scoreService->calculateSidang($sidangClean);
            NilaiPklSidang::updateOrCreate(
                ['pkl_penempatan_id' => $p->id],
                array_merge($sidangClean, $calc, [
                    'penguji_1_pegawai_id' => $this->penguji1Id ?: null,
                    'penguji_1_nama' => $this->penguji1Id ? null : (trim($this->penguji1Nama) ?: null),
                    'penguji_2_pegawai_id' => $this->penguji2Id ?: null,
                    'penguji_2_nama' => $this->penguji2Id ? null : (trim($this->penguji2Nama) ?: null),
                    'tanggal_sidang' => $this->tanggalSidang ?: null,
                    'catatan_sidang' => trim($this->catatanSidang) ?: null,
                ])
            );
        }

        $na = $scoreService->recalculatePenempatan($p);
        NilaiPklAkhir::where('id', $na->id)->update([
            'deskripsi_manual' => trim($this->formDeskripsiManual) ?: null,
        ]);

        $this->showGradeModal = false;
        session()->flash('pkl_success', "Nilai PKL {$this->activeSiswaNama} berhasil disimpan & dihitung ulang.");
    }

    public function getLivePreviewProperty(): array
    {
        $tpVals = [];
        foreach ($this->tpRows as $row) {
            if ($row['skor'] !== null && $row['skor'] !== '' && is_numeric($row['skor'])) {
                $tpVals[] = (float) $row['skor'];
            }
        }
        $dudi = ! empty($tpVals) ? round(array_sum($tpVals) / count($tpVals), 2) : null;
        $sidangCalc = app(PklScoreService::class)->calculateSidang($this->rubricScores);
        $sidang = $sidangCalc['nilai_sidang'];

        $totalBobot = max(1, $this->activeBobotDudi + $this->activeBobotSidang);
        $akhir = null;
        if ($this->activeBobotDudi > 0 && $this->activeBobotSidang > 0 && $dudi !== null && $sidang !== null) {
            $akhir = round((($dudi * $this->activeBobotDudi) + ($sidang * $this->activeBobotSidang)) / $totalBobot, 2);
        } elseif ($this->activeBobotSidang === 0 && $dudi !== null) {
            $akhir = $dudi;
        } elseif ($this->activeBobotDudi === 0 && $sidang !== null) {
            $akhir = $sidang;
        }

        return [
            'dudi' => $dudi,
            'sidang_calc' => $sidangCalc,
            'sidang' => $sidang,
            'akhir' => $akhir,
        ];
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

        $penempatans = ($this->selectedSemesterId && $this->selectedRombelId)
            ? PklPenempatan::with(['siswa.rombel.jurusan', 'dudi', 'periode', 'nilaiTps', 'nilaiSidang', 'nilaiAkhir'])
                ->where('semester_id', $this->selectedSemesterId)
                ->whereHas('siswa', function ($q) {
                    $q->inRombel($this->selectedRombelId)
                        ->where('is_active', true)
                        ->where(fn ($s) => $s->whereNull('status')->orWhere('status', 'aktif'));
                    if (trim($this->search) !== '') {
                        $t = '%' . trim($this->search) . '%';
                        $q->where(fn ($s) => $s->where('nama', 'like', $t)->orWhere('nisn', 'like', $t)->orWhere('nipd', 'like', $t));
                    }
                })
                ->get()
                ->sortBy(fn ($p) => mb_strtolower((string) $p->siswa?->nama))
                ->values()
            : collect();

        $user = auth()->user();

        return view('pkl::livewire.pkl-penilaian-index', [
            'semesters' => $semesters,
            'rombels' => $rombels,
            'penempatans' => $penempatans,
            'pegawais' => Pegawai::where('is_active', true)->orderBy('nama_lengkap')->get(),
            'rubricComponents' => PklRubricDefinition::COMPONENTS,
            'canNilai' => $user && ($user->can('pkl.nilai') || $user->can('pkl.kelola')),
            'canCetak' => $user && ($user->can('pkl.cetak') || $user->can('rapor.cetak') || $user->isSuperAdmin()),
        ]);
    }
}
