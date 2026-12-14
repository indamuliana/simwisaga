<?php

namespace App\Modules\Ekstrakurikuler\Livewire;

use App\Core\Concerns\GuardsPermission;
use Livewire\Component;
use Livewire\Attributes\Layout;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Ekstrakurikuler\Services\EkstrakurikulerService;
use App\Modules\Ekstrakurikuler\Services\EkskulExcelService;
use App\Modules\Akademik\Models\Semester;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EkstrakurikulerPenilaian extends Component
{
    use GuardsPermission;
    public $ekskul_id;
    public $ekskul;
    public $semester_id;
    public $semester;

    // Periode Penilaian: STS 1, SAS, STS 2, SAT
    public $activePeriod = 'SAS';

    // Konfigurasi Bobot & Threshold Predikat (Bisa Diedit Langsung)
    public $bobot_presensi = 30;
    public $bobot_penilaian = 70;
    public $threshold_a = 90;
    public $threshold_b = 80;
    public $threshold_c = 70;

    // [siswa_id => [ 'nilai_asesmen', 'nilai_presensi', 'nilai_akhir', 'nilai_huruf', 'deskripsi' ]]
    public $nilaiData = [];

    // Filter
    public $search = '';

    protected $service;
    protected $excelService;

    public function boot(EkstrakurikulerService $service, EkskulExcelService $excelService)
    {
        $this->service = $service;
        $this->excelService = $excelService;
    }

    public function mount($ekskul_id)
    {
        $this->ekskul_id = $ekskul_id;
        $this->ekskul = Ekstrakurikuler::with(['pembina', 'instrukturUser'])->findOrFail($ekskul_id);

        $this->bobot_presensi = $this->ekskul->bobot_presensi ?? 30;
        $this->bobot_penilaian = $this->ekskul->bobot_penilaian ?? 70;
        $this->threshold_a = $this->ekskul->threshold_a ?? 90;
        $this->threshold_b = $this->ekskul->threshold_b ?? 80;
        $this->threshold_c = $this->ekskul->threshold_c ?? 70;

        $activeSemester = Semester::with('tahunAjaran')->where('is_active', true)->first();
        if ($activeSemester) {
            $this->semester_id = $activeSemester->id;
            $this->semester = $activeSemester;
        } else {
            $this->semester = Semester::with('tahunAjaran')->latest('id')->first();
            $this->semester_id = $this->semester?->id;
        }

        // Tentukan periode default berdasarkan semester aktif
        if ($this->semester && $this->semester->semester === 'genap') {
            $this->activePeriod = 'SAT';
        } else {
            $this->activePeriod = 'SAS';
        }

        $this->loadData();
    }

    public function updatedActivePeriod()
    {
        $this->loadData();
    }

    public function loadData()
    {
        // Hitung ulang akumulasi kehadiran terbaru terlebih dahulu
        $this->service->recalculateAttendance($this->ekskul_id, $this->semester_id);

        $anggotas = EkstrakurikulerAnggota::with('siswa.rombel')
            ->where('ekstrakurikuler_id', $this->ekskul_id)
            ->where('semester_id', $this->semester_id)
            ->where('status_keanggotaan', 'aktif')
            ->get();

        $this->nilaiData = [];
        foreach ($anggotas as $a) {
            $eval = $a->getEvaluationForPeriod($this->activePeriod, true);

            // Ambil asesmen sesuai activePeriod (terisolasi ketat per periode)
            $asesmen = $eval['asesmen'] ?? null;
            if ($asesmen === null) {
                if ($this->activePeriod === 'STS 1') {
                    $asesmen = $a->sts_1;
                } elseif ($this->activePeriod === 'SAS') {
                    $asesmen = $a->sas;
                } elseif ($this->activePeriod === 'STS 2') {
                    $asesmen = $a->sts_2;
                } elseif ($this->activePeriod === 'SAT') {
                    $asesmen = $a->sat;
                }
            }

            $presensi = $eval['nilai_presensi'] ?? ($a->nilai_presensi ?? $a->persentase_kehadiran ?? 100.0);

            $isManual = (bool) ($eval['predikat_manual'] ?? false);
            $finalScore = $eval['nilai_akhir'] ?? null;
            $rawPredikat = $eval['nilai_huruf'] ?? null;
            $predikat = EkstrakurikulerService::normalizePredikat($rawPredikat) ?? '';
            $deskripsi = $eval['deskripsi'] ?? '';

            if ($asesmen !== null && ($finalScore === null || $predikat === '' || empty($deskripsi))) {
                $calc = $this->calculateGrade((float) $presensi, (float) $asesmen);
                if ($finalScore === null) {
                    $finalScore = $calc['finalScore'];
                }
                if ($predikat === '') {
                    $predikat = $calc['predikat'];
                }
                if (empty($deskripsi)) {
                    $deskripsi = $calc['deskripsi'];
                }
            }

            $this->nilaiData[$a->siswa_id] = [
                'anggota_id' => $a->id,
                'nama' => $a->siswa?->nama ?? 'Siswa',
                'rombel' => $a->siswa?->rombel?->nama ?? '-',
                'nisn' => $a->siswa?->nisn ?? '-',
                'nilai_presensi' => $presensi,
                'nilai_asesmen' => $asesmen,
                'nilai_akhir' => $finalScore,
                'nilai_huruf' => $predikat,
                'predikat_manual' => $isManual,
                'deskripsi' => $deskripsi,
            ];
        }
    }

    public function updatedNilaiData($value, $key)
    {
        // $key format: "123.nilai_asesmen" atau "123.nilai_huruf"
        if (str_contains($key, '.nilai_asesmen')) {
            $parts = explode('.', $key);
            $siswaId = $parts[0];

            $val = $this->nilaiData[$siswaId]['nilai_asesmen'];
            $presensi = (float) ($this->nilaiData[$siswaId]['nilai_presensi'] ?? 100);
            $this->nilaiData[$siswaId]['predikat_manual'] = false;

            if ($val !== '' && $val !== null) {
                $valFloat = min(100, max(0, (float) $val));
                $this->nilaiData[$siswaId]['nilai_asesmen'] = $valFloat;

                $calc = $this->calculateGrade($presensi, $valFloat);
                $this->nilaiData[$siswaId]['nilai_akhir'] = $calc['finalScore'];
                $this->nilaiData[$siswaId]['nilai_huruf'] = $calc['predikat'];

                if (empty($this->nilaiData[$siswaId]['deskripsi'])) {
                    $this->nilaiData[$siswaId]['deskripsi'] = $calc['deskripsi'];
                }
            } else {
                $this->nilaiData[$siswaId]['nilai_akhir'] = null;
                $this->nilaiData[$siswaId]['nilai_huruf'] = '';
            }
        } elseif (str_contains($key, '.nilai_huruf')) {
            $parts = explode('.', $key);
            $siswaId = $parts[0];
            $norm = EkstrakurikulerService::normalizePredikat((string) $value);

            if ($norm) {
                $opts = EkstrakurikulerService::predikatOptions();
                $defaultScore = (float) ($opts[$norm]['default_score'] ?? 83);
                $wasManual = (bool) ($this->nilaiData[$siswaId]['predikat_manual'] ?? false);
                $oldDesc = trim((string) ($this->nilaiData[$siswaId]['deskripsi'] ?? ''));

                $this->nilaiData[$siswaId]['predikat_manual'] = true;
                $this->nilaiData[$siswaId]['nilai_huruf'] = $norm;
                $this->nilaiData[$siswaId]['nilai_akhir'] = $defaultScore;
                if ($this->nilaiData[$siswaId]['nilai_asesmen'] === '' || $this->nilaiData[$siswaId]['nilai_asesmen'] === null || $wasManual) {
                    $this->nilaiData[$siswaId]['nilai_asesmen'] = $defaultScore;
                }

                // Isi atau perbarui deskripsi default jika masih kosong atau berasal dari template auto-deskripsi
                if ($oldDesc === '' || $this->isAutoGeneratedDeskripsi($oldDesc)) {
                    $this->nilaiData[$siswaId]['deskripsi'] = $this->service->defaultDeskripsiForPredikat($norm, $this->ekskul->nama);
                }
            } else {
                $this->nilaiData[$siswaId]['predikat_manual'] = false;
                $this->nilaiData[$siswaId]['nilai_huruf'] = '';
                $this->nilaiData[$siswaId]['nilai_akhir'] = null;
                $this->nilaiData[$siswaId]['nilai_asesmen'] = null;
            }
        }
    }

    protected function isAutoGeneratedDeskripsi(string $desc): bool
    {
        foreach (EkstrakurikulerService::PREDIKAT_LIST as $p) {
            if ($desc === $this->service->defaultDeskripsiForPredikat($p, $this->ekskul->nama)) {
                return true;
            }
        }
        return false;
    }

    public function calculateGrade(float $presensi, float $asesmen): array
    {
        $finalScore = round(
            (($presensi * $this->bobot_presensi) / 100) + (($asesmen * $this->bobot_penilaian) / 100),
            2
        );

        $predikat = $this->service->resolvePredikatFromScore(
            $finalScore,
            (int) $this->threshold_a,
            (int) $this->threshold_b,
            (int) $this->threshold_c
        );
        $deskripsi = $this->service->defaultDeskripsiForPredikat($predikat, $this->ekskul->nama);

        return [
            'finalScore' => $finalScore,
            'predikat' => $predikat,
            'deskripsi' => $deskripsi,
        ];
    }

    public function generateDeskripsiSemua()
    {
        $this->guard('ekskul.kelola');

        foreach ($this->nilaiData as $siswaId => $row) {
            $norm = EkstrakurikulerService::normalizePredikat($row['nilai_huruf'] ?? null);
            if (!empty($row['predikat_manual']) && $norm) {
                $this->nilaiData[$siswaId]['deskripsi'] = $this->service->defaultDeskripsiForPredikat($norm, $this->ekskul->nama);
            } elseif ($row['nilai_asesmen'] !== null && $row['nilai_asesmen'] !== '') {
                $calc = $this->calculateGrade((float) $row['nilai_presensi'], (float) $row['nilai_asesmen']);
                $this->nilaiData[$siswaId]['deskripsi'] = $calc['deskripsi'];
            }
        }

        session()->flash('message', 'Deskripsi capaian rapor berhasil di-generate otomatis untuk seluruh siswa.');
    }

    public function saveNilai()
    {
        $this->guard('ekskul.kelola');

        $savedCount = 0;

        foreach ($this->nilaiData as $siswaId => $row) {
            $asesmen = $row['nilai_asesmen'];
            $isManual = (bool) ($row['predikat_manual'] ?? false);
            $manualPredikat = EkstrakurikulerService::normalizePredikat($row['nilai_huruf'] ?? null);

            if (($asesmen === '' || $asesmen === null) && (!$isManual || !$manualPredikat)) {
                continue;
            }

            $anggota = EkstrakurikulerAnggota::where('ekstrakurikuler_id', $this->ekskul_id)
                ->where('siswa_id', $siswaId)
                ->where('semester_id', $this->semester_id)
                ->first();

            if (!$anggota) {
                continue;
            }

            $presensi = (float) ($row['nilai_presensi'] ?? 100);

            if ($isManual && $manualPredikat) {
                $built = $this->service->buildEvaluationFromPredikat($manualPredikat, $this->ekskul->nama, $presensi);
                $asesmenFloat = ($asesmen !== '' && $asesmen !== null)
                    ? min(100, max(0, (float) $asesmen))
                    : $built['asesmen'];
                $periodEval = [
                    'asesmen' => $asesmenFloat,
                    'nilai_presensi' => $presensi,
                    'nilai_akhir' => $built['nilai_akhir'],
                    'nilai_huruf' => $built['nilai_huruf'],
                    'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) ?: $built['deskripsi'],
                    'predikat_manual' => true,
                ];
            } else {
                $asesmenFloat = min(100, max(0, (float) $asesmen));
                $calc = $this->calculateGrade($presensi, $asesmenFloat);
                $periodEval = [
                    'asesmen' => $asesmenFloat,
                    'nilai_presensi' => $presensi,
                    'nilai_akhir' => $calc['finalScore'],
                    'nilai_huruf' => $calc['predikat'],
                    'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) ?: $calc['deskripsi'],
                    'predikat_manual' => false,
                ];
            }

            $evaluations = $anggota->evaluations ?? [];
            $evaluations[$this->activePeriod] = $periodEval;

            // Tentukan ringkasan utama dari periode prioritas tertinggi yang sudah terisi (SAT > STS 2 > SAS > STS 1)
            $summaryEval = $evaluations['SAT']
                ?? $evaluations['STS 2']
                ?? $evaluations['SAS']
                ?? $evaluations['STS 1']
                ?? $periodEval;

            $updateData = [
                'nilai_angka' => $summaryEval['nilai_akhir'],
                'nilai_huruf' => $summaryEval['nilai_huruf'],
                'deskripsi' => $summaryEval['deskripsi'],
                'evaluations' => $evaluations,
            ];

            // Simpan ke kolom periode spesifik
            if ($this->activePeriod === 'STS 1') {
                $updateData['sts_1'] = $asesmenFloat;
            } elseif ($this->activePeriod === 'SAS') {
                $updateData['sas'] = $asesmenFloat;
            } elseif ($this->activePeriod === 'STS 2') {
                $updateData['sts_2'] = $asesmenFloat;
            } elseif ($this->activePeriod === 'SAT') {
                $updateData['sat'] = $asesmenFloat;
            }

            $anggota->update($updateData);

            $savedCount++;
        }

        session()->flash('message', "Nilai {$this->activePeriod} untuk {$savedCount} siswa berhasil disimpan dan tersinkronisasi ke Rapor.");
        $this->loadData();
    }

    public function exportExcel()
    {
        $spreadsheet = $this->excelService->exportRekap($this->ekskul_id, $this->semester_id);
        $fileName = 'Rekap_Nilai_' . str_replace(' ', '_', $this->ekskul->nama) . '_' . date('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $filteredList = collect($this->nilaiData);
        if ($this->search) {
            $q = strtolower($this->search);
            $filteredList = $filteredList->filter(function ($item) use ($q) {
                return str_contains(strtolower($item['nama']), $q)
                    || str_contains(strtolower($item['rombel']), $q)
                    || str_contains(strtolower($item['nisn']), $q);
            });
        }

        return view('ekstrakurikuler::livewire.penilaian', [
            'filteredList' => $filteredList,
            'totalSiswa' => count($this->nilaiData),
        ]);
    }
}
