<?php

namespace App\Modules\Ekstrakurikuler\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Ekstrakurikuler\Services\EkskulExcelService;
use App\Modules\Ekstrakurikuler\Services\EkstrakurikulerService;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\Rombel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class EkstrakurikulerRekap extends Component
{
    use WithPagination;

    public $semester_id;
    public $filterEkskul = '';
    public $filterRombel = '';
    public $filterPredikat = 'all';
    public $search = '';

    protected $excelService;

    public function boot(EkskulExcelService $excelService)
    {
        $this->excelService = $excelService;
    }

    public function mount()
    {
        $activeSemester = Semester::where('is_active', true)->first();
        $this->semester_id = $activeSemester?->id ?? Semester::latest('id')->first()?->id;
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingFilterEkskul()
    {
        $this->resetPage();
    }

    public function updatingFilterRombel()
    {
        $this->resetPage();
    }

    public function updatingFilterPredikat()
    {
        $this->resetPage();
    }

    public function exportExcel()
    {
        $query = EkstrakurikulerAnggota::with(['ekstrakurikuler', 'siswa.rombel', 'semester.tahunAjaran'])
            ->where('semester_id', $this->semester_id)
            ->where('status_keanggotaan', 'aktif');

        if ($this->filterEkskul) {
            $query->where('ekstrakurikuler_id', $this->filterEkskul);
        }
        if ($this->filterRombel) {
            $query->whereHas('siswa', fn($q) => $q->where('rombel_id', $this->filterRombel));
        }
        if ($this->search) {
            $query->whereHas('siswa', fn($q) => $q->where('nama', 'like', '%' . $this->search . '%'));
        }

        $items = $query->get();
        $semester = Semester::with('tahunAjaran')->find($this->semester_id);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Nilai Ekskul');

        // Header Title
        $sheet->setCellValue('A1', 'REKAPITULASI PENILAIAN EKSTRAKURIKULER');
        $sheet->mergeCells('A1:L1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $semName = $semester ? ucfirst($semester->semester) . ' ' . $semester->tahunAjaran->nama : '';
        $sheet->setCellValue('A2', "Semester: {$semName} | Tanggal Unduh: " . date('d/m/Y H:i'));
        $sheet->mergeCells('A2:L2');
        $sheet->getStyle('A2')->getFont()->setSize(10);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'No', 'NISN', 'Nama Siswa', 'Kelas', 'Ekstrakurikuler',
            'Kehadiran (%)', 'STS 1', 'SAS', 'STS 2', 'SAT',
            'Nilai Akhir', 'Predikat', 'Deskripsi Capaian'
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'];

        foreach ($headers as $idx => $title) {
            $sheet->setCellValue($cols[$idx] . '4', $title);
        }

        $sheet->getStyle('A4:M4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E40AF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $row = 5;
        $no = 1;
        foreach ($items as $item) {
            $evals = $item->evaluations ?? [];
            $formatPeriod = function (?string $periodKey, $rawScore) use ($evals) {
                $pred = $evals[$periodKey]['nilai_huruf'] ?? null;
                if ($pred && $rawScore !== null) {
                    return "{$pred} ({$rawScore})";
                }
                return $pred ?? ($rawScore ?? '-');
            };

            $sheet->setCellValue('A' . $row, $no++);
            $sheet->setCellValueExplicit('B' . $row, (string) ($item->siswa?->nisn ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, $item->siswa?->nama ?? '-');
            $sheet->setCellValue('D' . $row, $item->siswa?->rombel?->nama ?? '-');
            $sheet->setCellValue('E' . $row, $item->ekstrakurikuler?->nama ?? '-');
            $sheet->setCellValue('F' . $row, $item->persentase_kehadiran . '%');
            $sheet->setCellValue('G' . $row, $formatPeriod('STS 1', $item->sts_1));
            $sheet->setCellValue('H' . $row, $formatPeriod('SAS', $item->sas));
            $sheet->setCellValue('I' . $row, $formatPeriod('STS 2', $item->sts_2));
            $sheet->setCellValue('J' . $row, $formatPeriod('SAT', $item->sat));
            $sheet->setCellValue('K' . $row, $item->nilai_angka ?? '-');
            $sheet->setCellValue('L' . $row, $item->nilai_huruf ?? '-');
            $sheet->setCellValue('M' . $row, $item->deskripsi ?? '-');

            $row++;
        }

        $lastRow = max(5, $row - 1);
        $sheet->getStyle('A5:M' . $lastRow)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ]);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = 'Rekapitulasi_Ekskul_' . date('Ymd_His') . '.xlsx';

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
        $semesters = Semester::with('tahunAjaran')->orderByDesc('id')->get();
        $ekskuls = Ekstrakurikuler::where('is_active', true)->orderByDesc('is_wajib')->orderBy('nama')->get();
        $rombels = Rombel::orderBy('tingkat')->orderBy('nama')->get();

        $query = EkstrakurikulerAnggota::with(['ekstrakurikuler', 'siswa.rombel'])
            ->where('semester_id', $this->semester_id)
            ->where('status_keanggotaan', 'aktif');

        if ($this->filterEkskul) {
            $query->where('ekstrakurikuler_id', $this->filterEkskul);
        }

        if ($this->filterRombel) {
            $query->whereHas('siswa', fn($q) => $q->where('rombel_id', $this->filterRombel));
        }

        if ($this->filterPredikat !== 'all') {
            $normTarget = EkstrakurikulerService::normalizePredikat($this->filterPredikat);
            if ($normTarget === 'Sangat Baik') {
                $query->whereIn('nilai_huruf', ['Sangat Baik', 'A']);
            } elseif ($normTarget === 'Baik') {
                $query->whereIn('nilai_huruf', ['Baik', 'B']);
            } elseif ($normTarget === 'Cukup') {
                $query->whereIn('nilai_huruf', ['Cukup', 'C']);
            } elseif ($normTarget === 'Kurang Baik') {
                $query->whereIn('nilai_huruf', ['Kurang Baik', 'Kurang', 'D']);
            } elseif ($normTarget) {
                $query->where('nilai_huruf', $normTarget);
            }
        }

        if ($this->search) {
            $query->whereHas('siswa', function ($q) {
                $q->where('nama', 'like', '%' . $this->search . '%')
                    ->orWhere('nisn', 'like', '%' . $this->search . '%');
            });
        }

        // Hitung statistik
        $allMembers = (clone $query)->get();
        $totalMembers = $allMembers->count();
        $avgScore = $allMembers->whereNotNull('nilai_angka')->avg('nilai_angka');
        $avgAttendance = $allMembers->avg('persentase_kehadiran');

        $predikatCounts = array_fill_keys(EkstrakurikulerService::PREDIKAT_LIST, 0);
        foreach ($allMembers as $m) {
            $norm = EkstrakurikulerService::normalizePredikat($m->nilai_huruf);
            if ($norm && isset($predikatCounts[$norm])) {
                $predikatCounts[$norm]++;
            }
        }

        $rekapList = $query->paginate(20);

        return view('ekstrakurikuler::livewire.rekap', [
            'rekapList' => $rekapList,
            'semesters' => $semesters,
            'ekskuls' => $ekskuls,
            'rombels' => $rombels,
            'totalMembers' => $totalMembers,
            'avgScore' => $avgScore ? round($avgScore, 1) : '-',
            'avgAttendance' => $avgAttendance ? round($avgAttendance, 1) : 0,
            'predikatCounts' => $predikatCounts,
            'countA' => $predikatCounts['Sangat Baik'],
            'countB' => $predikatCounts['Baik'],
            'countC' => $predikatCounts['Cukup'],
            'countD' => $predikatCounts['Kurang Baik'] + $predikatCounts['Sangat Kurang'],
        ]);
    }
}
