<?php

namespace App\Modules\Ekstrakurikuler\Livewire;

use App\Core\Concerns\GuardsPermission;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Ekstrakurikuler\Models\EkskulPresensi;
use App\Modules\Ekstrakurikuler\Services\EkstrakurikulerService;
use App\Modules\Ekstrakurikuler\Services\EkskulExcelService;
use App\Modules\Ekstrakurikuler\Services\UpdSenbudMasterImportService;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Models\Semester;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EkstrakurikulerAnggotaIndex extends Component
{
    use WithPagination, WithFileUploads, GuardsPermission;

    public $activeTab = 'anggota'; // anggota, kepatuhan, import

    public $semester_id;
    public $filterRombel = '';
    public $filterTingkat = ''; // '', 'X', 'XI', 'XII'
    public $filterStatus = 'aktif'; // aktif, pindah, all
    public $search = '';

    // Drill-down UPD: jika null tampilkan daftar seluruh UPD, jika terisi tampilkan detail siswa anggota UPD tsb
    public $selectedEkskulDetailId = null;

    // Quick add modal (tambah manual umum)
    public $showAddModal = false;
    public $selectedEkskulId = '';
    public $searchSiswaQuery = '';
    public $selectedSiswaIds = [];
    public $siswaSearchResults = [];

    // Targeted Enroll Modal (khusus dari tab Audit Kepatuhan tanpa perlu cari siswa)
    public $showEnrollModal = false;
    public $enrollingSiswaId = null;
    public $enrollingSiswaInfo = null;
    public $enrollingMissingPramuka = false;
    public $enrollingTargetEkskulId = '';
    public $pramukaEkskulId = null;

    // Transfer / Mutasi modal (Single atau Massal)
    public $showTransferModal = false;
    public $transferAnggotaId = null;
    public $selectedAnggotaIdsForTransfer = [];
    public $isMassTransfer = false;
    public $targetEkskulId = '';
    public $transferCatatan = '';
    public $transferAnggotaInfo = null;

    // Excel import masal per UPD pilihan atau Master Gabungan
    public string $importMode = 'master'; // 'master' | 'per_ekskul'
    public $selectedImportEkskulId = '';
    public $importFile;
    public $importPreviewData = null;

    // Import Master Gabungan (UPD + Nilai STS/SAS + Senbud + Mapil)
    public $masterImportFile;
    public $masterPreviewData = null;
    public bool $masterSyncUpd = true;
    public bool $masterSyncSenbud = true;
    public bool $masterSyncMapil = true;
    public bool $masterAutoPramuka = true;
    public bool $masterReplaceChoices = false;

    protected $service;
    protected $excelService;
    protected $masterImportService;

    public function boot(
        EkstrakurikulerService $service,
        EkskulExcelService $excelService,
        UpdSenbudMasterImportService $masterImportService
    ) {
        $this->service = $service;
        $this->excelService = $excelService;
        $this->masterImportService = $masterImportService;
    }

    public function mount()
    {
        $activeSemester = Semester::where('is_active', true)->first();
        if ($activeSemester) {
            $this->semester_id = $activeSemester->id;
        } else {
            $this->semester_id = Semester::latest('id')->first()?->id;
        }
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingFilterRombel()
    {
        $this->resetPage();
    }

    public function selectEkskul($ekskulId)
    {
        $this->selectedEkskulDetailId = $ekskulId;
        $this->selectedAnggotaIdsForTransfer = [];
        $this->search = '';
        $this->resetPage();
    }

    public function clearSelectedEkskul()
    {
        $this->selectedEkskulDetailId = null;
        $this->selectedAnggotaIdsForTransfer = [];
        $this->search = '';
        $this->resetPage();
    }

    public function autoEnrollPramuka()
    {
        $this->guard('ekskul.kelola');

        $result = $this->service->autoEnrollPramukaKelasX($this->semester_id);
        if ($result['success']) {
            session()->flash('message', $result['message']);
        } else {
            session()->flash('error', $result['message']);
        }
    }

    public function openAddModal(?int $preselectedEkskulId = null)
    {
        $this->reset(['selectedEkskulId', 'searchSiswaQuery', 'selectedSiswaIds', 'siswaSearchResults']);
        $this->selectedEkskulId = $preselectedEkskulId ?: $this->selectedEkskulDetailId ?: '';
        $this->showAddModal = true;
    }

    public function updatedSearchSiswaQuery()
    {
        if (strlen($this->searchSiswaQuery) >= 2) {
            $this->siswaSearchResults = Siswa::with('rombel')
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('nama', 'like', '%' . $this->searchSiswaQuery . '%')
                        ->orWhere('nisn', 'like', '%' . $this->searchSiswaQuery . '%')
                        ->orWhere('nipd', 'like', '%' . $this->searchSiswaQuery . '%');
                })
                ->take(15)
                ->get();
        } else {
            $this->siswaSearchResults = [];
        }
    }

    public function saveAddAnggota()
    {
        $this->guard('ekskul.kelola');

        $this->validate([
            'selectedEkskulId' => 'required|exists:ekstrakurikulers,id',
            'selectedSiswaIds' => 'required|array|min:1',
        ]);

        $ekskul = Ekstrakurikuler::findOrFail($this->selectedEkskulId);
        $added = 0;
        $limitSkippedNames = [];

        foreach ($this->selectedSiswaIds as $siswaId) {
            if (!$ekskul->is_wajib && $this->service->countActiveChoiceUpds((int) $siswaId, (int) $this->semester_id, $ekskul->id) >= EkstrakurikulerService::MAX_CHOICE_UPDS) {
                $siswaModel = Siswa::find($siswaId);
                $limitSkippedNames[] = $siswaModel?->nama ?? "ID {$siswaId}";
                continue;
            }

            $anggota = EkstrakurikulerAnggota::firstOrCreate(
                [
                    'ekstrakurikuler_id' => $ekskul->id,
                    'siswa_id' => $siswaId,
                    'semester_id' => $this->semester_id,
                ],
                [
                    'status_keanggotaan' => 'aktif',
                    'nilai_presensi' => 100,
                    'persentase_kehadiran' => 100.00,
                ]
            );

            if ($anggota->status_keanggotaan !== 'aktif') {
                $anggota->update(['status_keanggotaan' => 'aktif']);
            }

            $added++;
        }

        if ($added > 0) {
            $msg = "Berhasil mendaftarkan {$added} siswa ke UPD {$ekskul->nama}.";
            if (!empty($limitSkippedNames)) {
                $msg .= ' Dilewati (sudah maks. ' . EkstrakurikulerService::MAX_CHOICE_UPDS . ' UPD pilihan): ' . implode(', ', $limitSkippedNames) . '.';
            }
            session()->flash('message', $msg);
        } elseif (!empty($limitSkippedNames)) {
            session()->flash('error', 'Siswa sudah mencapai batas maksimal ' . EkstrakurikulerService::MAX_CHOICE_UPDS . ' UPD pilihan aktif: ' . implode(', ', $limitSkippedNames) . '. Gunakan fitur Pindah UPD jika ingin mengganti.');
        }

        $this->showAddModal = false;
    }

    public function openEnrollSiswaModal(int $siswaId, bool $missingPramuka = false)
    {
        $this->enrollingSiswaId = $siswaId;
        $this->enrollingSiswaInfo = Siswa::with('rombel')->findOrFail($siswaId);
        $this->enrollingMissingPramuka = $missingPramuka;

        $pramuka = Ekstrakurikuler::where('is_wajib', true)->where('is_active', true)->first();
        $this->pramukaEkskulId = $pramuka?->id;
        $this->enrollingTargetEkskulId = '';

        $this->showEnrollModal = true;
    }

    public function quickEnrollPramuka()
    {
        $this->guard('ekskul.kelola');

        if (!$this->enrollingSiswaId || !$this->pramukaEkskulId) {
            return;
        }

        $pramuka = Ekstrakurikuler::find($this->pramukaEkskulId);

        $anggota = EkstrakurikulerAnggota::firstOrCreate(
            [
                'ekstrakurikuler_id' => $this->pramukaEkskulId,
                'siswa_id' => $this->enrollingSiswaId,
                'semester_id' => $this->semester_id,
            ],
            [
                'status_keanggotaan' => 'aktif',
                'nilai_presensi' => 100,
                'persentase_kehadiran' => 100.00,
            ]
        );

        if ($anggota->status_keanggotaan !== 'aktif') {
            $anggota->update(['status_keanggotaan' => 'aktif']);
        }

        $namaSiswa = $this->enrollingSiswaInfo?->nama ?? 'Siswa';
        session()->flash('message', "Siswa {$namaSiswa} berhasil didaftarkan ke {$pramuka->nama}.");
        $this->showEnrollModal = false;
    }

    public function saveEnrollSiswa()
    {
        $this->guard('ekskul.kelola');

        $this->validate([
            'enrollingTargetEkskulId' => 'required|exists:ekstrakurikulers,id',
        ]);

        $ekskul = Ekstrakurikuler::findOrFail($this->enrollingTargetEkskulId);
        $namaSiswa = $this->enrollingSiswaInfo?->nama ?? 'Siswa';

        if (!$ekskul->is_wajib && $this->service->countActiveChoiceUpds((int) $this->enrollingSiswaId, (int) $this->semester_id, $ekskul->id) >= EkstrakurikulerService::MAX_CHOICE_UPDS) {
            session()->flash('error', "Siswa {$namaSiswa} sudah mencapai batas maksimal " . EkstrakurikulerService::MAX_CHOICE_UPDS . " UPD pilihan aktif. Gunakan Pindah UPD jika ingin mengganti.");
            $this->showEnrollModal = false;
            return;
        }

        $anggota = EkstrakurikulerAnggota::firstOrCreate(
            [
                'ekstrakurikuler_id' => $ekskul->id,
                'siswa_id' => $this->enrollingSiswaId,
                'semester_id' => $this->semester_id,
            ],
            [
                'status_keanggotaan' => 'aktif',
                'nilai_presensi' => 100,
                'persentase_kehadiran' => 100.00,
            ]
        );

        if ($anggota->status_keanggotaan !== 'aktif') {
            $anggota->update(['status_keanggotaan' => 'aktif']);
        }

        session()->flash('message', "Siswa {$namaSiswa} berhasil didaftarkan ke UPD {$ekskul->nama}.");
        $this->showEnrollModal = false;
    }

    public function openTransferModal($anggotaId)
    {
        $this->isMassTransfer = false;
        $this->transferAnggotaId = $anggotaId;
        $this->transferAnggotaInfo = EkstrakurikulerAnggota::with(['siswa.rombel', 'ekstrakurikuler'])->findOrFail($anggotaId);
        $this->targetEkskulId = '';
        $this->transferCatatan = 'Pindah minat bakat UPD pada periode rapor ini';
        $this->showTransferModal = true;
    }

    public function openMassTransferModal()
    {
        if (empty($this->selectedAnggotaIdsForTransfer)) {
            session()->flash('error', 'Silakan pilih minimal satu siswa untuk dipindahkan.');
            return;
        }

        $this->isMassTransfer = true;
        $this->transferAnggotaId = null;
        $this->transferAnggotaInfo = null;
        $this->targetEkskulId = '';
        $this->transferCatatan = 'Mutasi massal siswa ke UPD pilihan baru';
        $this->showTransferModal = true;
    }

    public function executeTransfer()
    {
        $this->guard('ekskul.kelola');

        $this->validate([
            'targetEkskulId' => 'required|exists:ekstrakurikulers,id',
        ]);

        $targetEkskul = Ekstrakurikuler::findOrFail($this->targetEkskulId);

        if ($this->isMassTransfer) {
            // Mutasi Massal
            $movedCount = 0;
            $anggotasToMove = EkstrakurikulerAnggota::with('siswa')
                ->whereIn('id', $this->selectedAnggotaIdsForTransfer)
                ->get();

            foreach ($anggotasToMove as $oldAnggota) {
                if ($oldAnggota->ekstrakurikuler_id == $targetEkskul->id) {
                    continue; // Skip jika sudah di ekskul yang sama
                }

                $oldAnggota->update([
                    'status_keanggotaan' => 'pindah',
                    'catatan_pindah' => $this->transferCatatan ?: "Pindah ke {$targetEkskul->nama}",
                ]);

                EkstrakurikulerAnggota::firstOrCreate(
                    [
                        'ekstrakurikuler_id' => $targetEkskul->id,
                        'siswa_id' => $oldAnggota->siswa_id,
                        'semester_id' => $this->semester_id,
                    ],
                    [
                        'status_keanggotaan' => 'aktif',
                        'nilai_presensi' => 100,
                        'persentase_kehadiran' => 100.00,
                    ]
                );
                $movedCount++;
            }

            session()->flash('message', "Berhasil memindahkan {$movedCount} siswa ke UPD {$targetEkskul->nama}.");
            $this->selectedAnggotaIdsForTransfer = [];
        } else {
            // Mutasi Single
            $oldAnggota = EkstrakurikulerAnggota::findOrFail($this->transferAnggotaId);

            if ($oldAnggota->ekstrakurikuler_id == $targetEkskul->id) {
                session()->flash('error', 'UPD tujuan harus berbeda dari UPD saat ini.');
                return;
            }

            $oldAnggota->update([
                'status_keanggotaan' => 'pindah',
                'catatan_pindah' => $this->transferCatatan ?: "Pindah ke {$targetEkskul->nama}",
            ]);

            EkstrakurikulerAnggota::firstOrCreate(
                [
                    'ekstrakurikuler_id' => $targetEkskul->id,
                    'siswa_id' => $oldAnggota->siswa_id,
                    'semester_id' => $this->semester_id,
                ],
                [
                    'status_keanggotaan' => 'aktif',
                    'nilai_presensi' => 100,
                    'persentase_kehadiran' => 100.00,
                ]
            );

            session()->flash('message', "Siswa {$oldAnggota->siswa->nama} berhasil dipindahkan ke UPD {$targetEkskul->nama}.");
        }

        $this->showTransferModal = false;
    }

    public function removeAnggota($anggotaId)
    {
        $this->guard('ekskul.kelola');

        $anggota = EkstrakurikulerAnggota::with('siswa', 'ekstrakurikuler')->findOrFail($anggotaId);
        $namaSiswa = $anggota->siswa->nama ?? 'Siswa';
        $namaEkskul = $anggota->ekstrakurikuler->nama ?? 'UPD';

        $anggota->delete();
        session()->flash('message', "Siswa {$namaSiswa} berhasil dikeluarkan dari UPD {$namaEkskul}.");
    }

    public function downloadTemplatePerEkskul()
    {
        if (!$this->selectedImportEkskulId) {
            session()->flash('error', 'Silakan pilih Unit Pengembangan Diri (UPD) pilihan terlebih dahulu.');
            return;
        }

        $ekskul = Ekstrakurikuler::findOrFail($this->selectedImportEkskulId);
        if ($ekskul->is_wajib) {
            session()->flash('error', 'Import Excel hanya berlaku untuk UPD Pilihan.');
            return;
        }

        $spreadsheet = $this->excelService->generateTemplateForEkskul($ekskul->id);
        $fileName = 'Template_UPD_' . \Illuminate\Support\Str::slug($ekskul->nama, '_') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function updatedImportFile()
    {
        $this->processUploadPreview();
    }

    public function processUploadPreview()
    {
        $this->validate([
            'selectedImportEkskulId' => 'required|exists:ekstrakurikulers,id',
            'importFile' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        try {
            $path = $this->importFile->getRealPath();
            $ext = strtolower($this->importFile->getClientOriginalExtension() ?: pathinfo($path, PATHINFO_EXTENSION) ?: 'xlsx');
            $cleanTempPath = tempnam(sys_get_temp_dir(), 'srg_upd_') . '.' . $ext;
            copy($path, $cleanTempPath);

            $this->importPreviewData = $this->excelService->previewImportPerEkskul(
                $cleanTempPath,
                (int) $this->selectedImportEkskulId,
                $this->semester_id
            );

            @unlink($cleanTempPath);
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal memproses file Excel: ' . $e->getMessage());
            $this->importPreviewData = null;
        }
    }

    public function cancelImportPreview()
    {
        $this->importFile = null;
        $this->importPreviewData = null;
    }

    public function commitImport()
    {
        $this->guard('ekskul.kelola');

        if (!$this->importPreviewData || empty($this->importPreviewData['rows'])) {
            session()->flash('error', 'Tidak ada data valid untuk diimpor.');
            return;
        }

        $validRows = array_filter($this->importPreviewData['rows'], fn($r) => $r['is_valid'] && !empty($r['siswa_id']));

        if (empty($validRows)) {
            session()->flash('error', 'Tidak ditemukan baris data siswa yang valid untuk diproses.');
            return;
        }

        try {
            $result = $this->excelService->commitImportPerEkskul(
                $validRows,
                $this->importPreviewData['target_ekskul_id'],
                $this->semester_id
            );

            $msg = "Sukses! Berhasil memproses {$result['total_processed']} siswa ke UPD {$result['target_ekskul_nama']}";
            $parts = [];
            if ($result['new_count'] > 0) {
                $parts[] = "{$result['new_count']} siswa baru";
            }
            if (!empty($result['second_count'])) {
                $parts[] = "{$result['second_count']} tambah UPD ke-2";
            }
            if ($result['transfer_count'] > 0) {
                $parts[] = "{$result['transfer_count']} siswa mutasi";
            }
            if (!empty($parts)) {
                $msg .= ' (' . implode(', ', $parts) . ').';
            } else {
                $msg .= '.';
            }

            session()->flash('message', $msg);
            $this->importFile = null;
            $this->importPreviewData = null;
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal menyimpan data import: ' . $e->getMessage());
        }
    }

    // --- Import Master Gabungan (CSV/Excel: UPD + Nilai STS/SAS + Seni Budaya + Mapel Pilihan) ---

    public function downloadMasterTemplate()
    {
        $spreadsheet = $this->masterImportService->generateMasterTemplate();
        $fileName = 'Template_Master_UPD_Senbud_Mapil_' . date('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function updatedMasterImportFile()
    {
        $this->processMasterPreview();
    }

    public function processMasterPreview()
    {
        $this->validate([
            'masterImportFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:8192',
        ]);

        try {
            $path = $this->masterImportFile->getRealPath();
            $ext = strtolower($this->masterImportFile->getClientOriginalExtension() ?: pathinfo($path, PATHINFO_EXTENSION) ?: 'csv');
            $cleanTempPath = tempnam(sys_get_temp_dir(), 'srg_master_') . '.' . $ext;
            copy($path, $cleanTempPath);

            $this->masterPreviewData = $this->masterImportService->parseAndPreview($cleanTempPath, (int) $this->semester_id);
            @unlink($cleanTempPath);
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal membaca file Master Gabungan: ' . $e->getMessage());
            $this->masterPreviewData = null;
        }
    }

    public function cancelMasterPreview()
    {
        $this->masterImportFile = null;
        $this->masterPreviewData = null;
    }

    public function commitMasterImport()
    {
        $this->guard('ekskul.kelola');

        if (!$this->masterPreviewData || empty($this->masterPreviewData['rows'])) {
            session()->flash('error', 'Tidak ada data pratinjau untuk diproses.');
            return;
        }

        try {
            $result = $this->masterImportService->commitImport($this->masterPreviewData, (int) $this->semester_id, [
                'sync_upd' => $this->masterSyncUpd,
                'sync_senbud' => $this->masterSyncSenbud,
                'sync_mapil' => $this->masterSyncMapil,
                'auto_enroll_pramuka' => $this->masterAutoPramuka,
                'replace_student_choices' => $this->masterReplaceChoices,
                'clean_dummy' => false,
            ]);

            session()->flash(
                'message',
                "Sinkronisasi Master selesai! {$result['students_processed']} siswa diproses: "
                . "{$result['upd_memberships_synced']} keanggotaan UPD pilihan ({$result['upd_sts_saved']} STS, {$result['upd_sas_saved']} SAS), "
                . "{$result['senbud_synced']} Seni Budaya, {$result['mapil_synced']} Mapel Pilihan, {$result['pramuka_enrolled']} Pramuka Wajib X."
            );

            $this->masterImportFile = null;
            $this->masterPreviewData = null;
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal menyimpan Import Master Gabungan: ' . $e->getMessage());
        }
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $semesters = Semester::with('tahunAjaran')->orderByDesc('id')->get();
        $rombels = Rombel::orderBy('tingkat')->orderBy('nama')->get();

        // 1. Ambil seluruh list UPD aktif
        $allEkskuls = Ekstrakurikuler::where('is_active', true)
            ->with(['pembina', 'instrukturUser'])
            ->orderByDesc('is_wajib')
            ->orderBy('nama')
            ->get();

        // Hitung statistik anggota dan sesi per UPD pada semester aktif
        $anggotaCounts = EkstrakurikulerAnggota::where('semester_id', $this->semester_id)
            ->where('status_keanggotaan', 'aktif')
            ->selectRaw('ekstrakurikuler_id, count(*) as total')
            ->groupBy('ekstrakurikuler_id')
            ->pluck('total', 'ekstrakurikuler_id')
            ->all();

        $presensiCounts = EkskulPresensi::where('semester_id', $this->semester_id)
            ->selectRaw('ekstrakurikuler_id, count(*) as total')
            ->groupBy('ekstrakurikuler_id')
            ->pluck('total', 'ekstrakurikuler_id')
            ->all();

        // 2. Data Detail Anggota jika suatu UPD sedang diklik / dipilih
        $selectedEkskulModel = null;
        $anggotas = collect();

        if ($this->selectedEkskulDetailId) {
            $selectedEkskulModel = Ekstrakurikuler::with(['pembina', 'instrukturUser'])->find($this->selectedEkskulDetailId);

            $query = EkstrakurikulerAnggota::with(['ekstrakurikuler', 'siswa.rombel'])
                ->where('semester_id', $this->semester_id)
                ->where('ekstrakurikuler_id', $this->selectedEkskulDetailId);

            if ($this->filterStatus !== 'all') {
                $query->where('status_keanggotaan', $this->filterStatus);
            }

            if ($this->filterRombel) {
                $query->whereHas('siswa', fn($q) => $q->where('rombel_id', $this->filterRombel));
            }

            if ($this->search) {
                $query->whereHas('siswa', function ($q) {
                    $q->where('nama', 'like', '%' . $this->search . '%')
                        ->orWhere('nisn', 'like', '%' . $this->search . '%')
                        ->orWhere('nipd', 'like', '%' . $this->search . '%');
                });
            }

            $anggotas = $query->orderBy('status_keanggotaan')->paginate(20);
        }

        // 3. Data Audit Kepatuhan
        $complianceData = null;
        if ($this->activeTab === 'kepatuhan') {
            $complianceData = $this->service->checkStudentCompliance(
                $this->semester_id,
                $this->filterRombel ?: null,
                $this->filterTingkat ?: null
            );
        }

        return view('ekstrakurikuler::livewire.anggota-index', [
            'allEkskuls' => $allEkskuls,
            'choiceEkskuls' => $allEkskuls->where('is_wajib', false)->values(),
            'anggotaCounts' => $anggotaCounts,
            'presensiCounts' => $presensiCounts,
            'selectedEkskulModel' => $selectedEkskulModel,
            'anggotas' => $anggotas,
            'semesters' => $semesters,
            'rombels' => $rombels,
            'complianceData' => $complianceData,
        ]);
    }
}
