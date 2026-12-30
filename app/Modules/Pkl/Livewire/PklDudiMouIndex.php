<?php

namespace App\Modules\Pkl\Livewire;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Services\PklDudiMouExcelService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class PklDudiMouIndex extends Component
{
    use WithFileUploads, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $filterJurusanId = null;

    #[Url]
    public string $filterRuangLingkup = '';

    #[Url]
    public string $filterMouStatus = '';

    // Modal Form Tambah / Edit
    public bool $showFormModal = false;
    public ?int $editDudiId = null;
    public string $nama = '';
    public array $ruangLingkup = [];
    public array $jurusanIds = [];
    public string $alamat = '';
    public string $kota = '';
    public string $namaPic = '';
    public string $jabatanPic = '';
    public string $kontakPic = '';
    public $tahunPertamaMou = '';
    public string $tanggalMou = '';
    public $tahunHabisMou = '';
    public bool $isActive = true;

    // Modal Impor Excel
    public bool $showImportModal = false;
    public $importFile = null;
    public ?array $importPreview = null;

    private function authorizeKelola(): void
    {
        abort_unless(auth()->user()->can('pkl.kelola'), 403, 'Anda tidak memiliki hak akses mengelola data DUDI / MoU.');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterJurusanId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterRuangLingkup(): void
    {
        $this->resetPage();
    }

    public function updatedFilterMouStatus(): void
    {
        $this->resetPage();
    }

    public function setMouStatusFilter(string $status): void
    {
        $this->filterMouStatus = $this->filterMouStatus === $status ? '' : $status;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'filterJurusanId', 'filterRuangLingkup', 'filterMouStatus']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorizeKelola();
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function editDudi(int $id): void
    {
        $this->authorizeKelola();
        $d = PklDudi::with('jurusans')->findOrFail($id);

        $this->resetValidation();
        $this->editDudiId = $d->id;
        $this->nama = (string) $d->nama;
        $this->ruangLingkup = is_array($d->ruang_lingkup) ? array_values($d->ruang_lingkup) : [];
        $this->jurusanIds = $d->jurusans->pluck('id')->map(fn ($v) => (string) $v)->values()->all();
        $this->alamat = (string) ($d->alamat ?? '');
        $this->kota = (string) ($d->kota ?? '');
        $this->namaPic = (string) ($d->kontak_nama ?? '');
        $this->jabatanPic = (string) ($d->pic_jabatan ?? '');
        $this->kontakPic = (string) ($d->kontak_telepon ?? '');
        $this->tahunPertamaMou = $d->tahun_pertama_mou !== null ? (string) $d->tahun_pertama_mou : '';
        $this->tanggalMou = $d->tanggal_mou ? $d->tanggal_mou->format('Y-m-d') : '';
        $this->tahunHabisMou = $d->tahun_habis_mou !== null ? (string) $d->tahun_habis_mou : '';
        $this->isActive = (bool) $d->is_active;
        $this->showFormModal = true;
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->reset([
            'editDudiId',
            'nama',
            'ruangLingkup',
            'jurusanIds',
            'alamat',
            'kota',
            'namaPic',
            'jabatanPic',
            'kontakPic',
            'tahunPertamaMou',
            'tanggalMou',
            'tahunHabisMou',
        ]);
        $this->isActive = true;
    }

    public function saveDudi(): void
    {
        $this->authorizeKelola();

        $this->tahunPertamaMou = trim((string) $this->tahunPertamaMou);
        $this->tahunHabisMou = trim((string) $this->tahunHabisMou);

        $rules = [
            'nama' => 'required|string|max:190',
            'ruangLingkup' => 'array',
            'ruangLingkup.*' => 'in:' . implode(',', array_keys(PklDudi::RUANG_LINGKUP_OPTIONS)),
            'jurusanIds' => 'array',
            'jurusanIds.*' => 'integer|exists:jurusans,id',
            'alamat' => 'nullable|string|max:1000',
            'kota' => 'nullable|string|max:100',
            'namaPic' => 'nullable|string|max:150',
            'jabatanPic' => 'nullable|string|max:150',
            'kontakPic' => 'nullable|string|max:50',
            'tahunPertamaMou' => 'nullable|integer|min:1990|max:2100',
            'tanggalMou' => 'nullable|date',
            'tahunHabisMou' => 'nullable|integer|min:1990|max:2100' . ($this->tahunPertamaMou !== '' ? '|gte:tahunPertamaMou' : ''),
        ];

        $this->validate($rules, [
            'nama.required' => 'Nama perusahaan wajib diisi.',
            'tahunHabisMou.gte' => 'Tahun habis MoU tidak boleh lebih kecil dari tahun pertama kali MoU.',
        ]);

        $cleanScopes = array_values(array_intersect(
            array_keys(PklDudi::RUANG_LINGKUP_OPTIONS),
            array_values(array_unique($this->ruangLingkup))
        ));

        $cleanJurusanIds = array_values(array_unique(array_filter(array_map('intval', $this->jurusanIds))));

        DB::transaction(function () use ($cleanScopes, $cleanJurusanIds) {
            $dudi = PklDudi::updateOrCreate(
                ['id' => $this->editDudiId],
                [
                    'nama' => trim($this->nama),
                    'ruang_lingkup' => ! empty($cleanScopes) ? $cleanScopes : null,
                    'alamat' => trim($this->alamat) ?: null,
                    'kota' => trim($this->kota) ?: null,
                    'kontak_nama' => trim($this->namaPic) ?: null,
                    'pic_jabatan' => trim($this->jabatanPic) ?: null,
                    'kontak_telepon' => trim($this->kontakPic) ?: null,
                    'tahun_pertama_mou' => $this->tahunPertamaMou !== '' ? (int) $this->tahunPertamaMou : null,
                    'tanggal_mou' => $this->tanggalMou !== '' ? $this->tanggalMou : null,
                    'tahun_habis_mou' => $this->tahunHabisMou !== '' ? (int) $this->tahunHabisMou : null,
                    'is_active' => $this->isActive,
                ]
            );

            $dudi->jurusans()->sync($cleanJurusanIds);
        });

        $msg = $this->editDudiId ? 'Data DUDI / MoU berhasil diperbarui.' : 'Data DUDI / MoU baru berhasil ditambahkan.';
        $this->closeFormModal();
        session()->flash('pkl_success', $msg);
    }

    public function deleteDudi(int $id): void
    {
        $this->authorizeKelola();
        $dudi = PklDudi::withCount('penempatans')->findOrFail($id);
        if ($dudi->penempatans_count > 0) {
            session()->flash('pkl_error', 'DUDI / Mitra Industri tidak dapat dihapus karena masih memiliki penempatan siswa PKL.');
            return;
        }
        $dudi->delete();
        session()->flash('pkl_success', 'Data DUDI / MoU berhasil dihapus.');
    }

    // --- IMPOR EXCEL ---
    public function openImportModal(): void
    {
        $this->authorizeKelola();
        $this->reset(['importFile', 'importPreview']);
        $this->resetValidation('importFile');
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
        $this->reset(['importFile', 'importPreview']);
        $this->resetValidation('importFile');
    }

    public function runImportPreview(): void
    {
        $this->authorizeKelola();
        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls|max:5120',
        ], [
            'importFile.required' => 'Pilih file Excel (.xlsx / .xls) terlebih dahulu.',
            'importFile.mimes' => 'Format file harus berupa Excel (.xlsx atau .xls).',
        ]);

        $preview = app(PklDudiMouExcelService::class)->previewImport($this->importFile->getRealPath());
        $this->importPreview = $preview;
    }

    public function commitImport(): void
    {
        $this->authorizeKelola();
        if (! $this->importPreview || empty($this->importPreview['rows'])) {
            session()->flash('pkl_error', 'Tidak ada data valid untuk diimpor.');
            return;
        }

        $result = app(PklDudiMouExcelService::class)->commitImport($this->importPreview['rows']);
        $this->closeImportModal();
        $this->resetPage();
        session()->flash(
            'pkl_success',
            "Impor Excel DUDI / MoU selesai: {$result['created']} data baru, {$result['updated']} data diperbarui."
        );
    }

    public static function applyFilters(
        Builder $query,
        string $search = '',
        ?int $jurusanId = null,
        string $ruangLingkup = '',
        string $mouStatus = ''
    ): Builder {
        $currentYear = (int) now()->year;

        $query->when(trim($search) !== '', function (Builder $q) use ($search) {
            $t = '%' . trim($search) . '%';
            $q->where(function (Builder $sub) use ($t) {
                $sub->where('nama', 'like', $t)
                    ->orWhere('alamat', 'like', $t)
                    ->orWhere('kota', 'like', $t)
                    ->orWhere('kontak_nama', 'like', $t)
                    ->orWhere('pic_jabatan', 'like', $t)
                    ->orWhere('kontak_telepon', 'like', $t);
            });
        });

        $query->when($jurusanId, function (Builder $q) use ($jurusanId) {
            $q->whereHas('jurusans', fn (Builder $sub) => $sub->where('jurusans.id', $jurusanId));
        });

        $query->when($ruangLingkup !== '', function (Builder $q) use ($ruangLingkup) {
            $q->whereJsonContains('ruang_lingkup', $ruangLingkup);
        });

        $query->when($mouStatus !== '', function (Builder $q) use ($mouStatus, $currentYear) {
            match ($mouStatus) {
                'aktif' => $q->where('tahun_habis_mou', '>', $currentYear),
                'akan_habis' => $q->where('tahun_habis_mou', '=', $currentYear),
                'kadaluarsa' => $q->where('tahun_habis_mou', '<', $currentYear),
                'tercatat' => $q->whereNull('tahun_habis_mou')
                    ->where(fn (Builder $sub) => $sub->whereNotNull('tanggal_mou')->orWhereNotNull('tahun_pertama_mou')),
                'mou_aktif_all' => $q->where(function (Builder $sub) use ($currentYear) {
                    $sub->where('tahun_habis_mou', '>', $currentYear)
                        ->orWhere(function (Builder $sub2) {
                            $sub2->whereNull('tahun_habis_mou')
                                ->where(fn (Builder $s) => $s->whereNotNull('tanggal_mou')->orWhereNotNull('tahun_pertama_mou'));
                        });
                }),
                'belum_mou' => $q->whereNull('tahun_habis_mou')
                    ->whereNull('tanggal_mou')
                    ->whereNull('tahun_pertama_mou'),
                default => null,
            };
        });

        return $query;
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $jurusans = Jurusan::orderBy('id')->get();
        $currentYear = (int) now()->year;

        // Ringkasan statistik global DUDI/MoU
        $allForStats = PklDudi::select(['id', 'tahun_pertama_mou', 'tanggal_mou', 'tahun_habis_mou'])->get();
        $stats = [
            'total' => $allForStats->count(),
            'aktif' => 0,
            'akan_habis' => 0,
            'kadaluarsa' => 0,
            'belum_mou' => 0,
        ];
        foreach ($allForStats as $item) {
            $status = $item->mou_status;
            if ($status === 'aktif' || $status === 'tercatat') {
                $stats['aktif']++;
            } elseif ($status === 'akan_habis') {
                $stats['akan_habis']++;
            } elseif ($status === 'kadaluarsa') {
                $stats['kadaluarsa']++;
            } else {
                $stats['belum_mou']++;
            }
        }

        $query = PklDudi::with(['jurusans'])
            ->withCount('penempatans')
            ->orderBy('nama');

        self::applyFilters(
            $query,
            $this->search,
            $this->filterJurusanId ? (int) $this->filterJurusanId : null,
            $this->filterRuangLingkup,
            $this->filterMouStatus
        );

        $dudis = $query->paginate(20);

        $hasActiveFilter = trim($this->search) !== ''
            || $this->filterJurusanId !== null
            || $this->filterRuangLingkup !== ''
            || $this->filterMouStatus !== '';

        return view('pkl::livewire.pkl-dudi-mou-index', [
            'dudis' => $dudis,
            'jurusans' => $jurusans,
            'stats' => $stats,
            'currentYear' => $currentYear,
            'hasActiveFilter' => $hasActiveFilter,
            'ruangLingkupOptions' => PklDudi::RUANG_LINGKUP_OPTIONS,
            'ruangLingkupShortLabels' => PklDudi::RUANG_LINGKUP_SHORT_LABELS,
            'mouStatusLabels' => PklDudi::MOU_STATUS_LABELS,
            'canKelola' => auth()->user()?->can('pkl.kelola') ?? false,
        ]);
    }
}
