<?php

namespace App\Modules\Penilaian\Services;

use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiMapelPilihanFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanHarian;
use App\Modules\Penilaian\Models\NilaiMapelPilihanSumatif;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MapelPilihanExcelService
{
    public const PERIOD_CONFIG = [
        '9M1' => [
            'label' => 'Blok 9M1 (Semester Ganjil)',
            'semester' => 'ganjil',
            'nh_key' => 'NH 9M1',
            'sumatif_key' => 'STS 1',
            'sumatif_field' => 'sts_1',
        ],
        '9M2' => [
            'label' => 'Blok 9M2 (Semester Ganjil)',
            'semester' => 'ganjil',
            'nh_key' => 'NH 9M2',
            'sumatif_key' => 'SAS',
            'sumatif_field' => 'sas',
        ],
        '9M3' => [
            'label' => 'Blok 9M3 (Semester Genap)',
            'semester' => 'genap',
            'nh_key' => 'NH 9M3',
            'sumatif_key' => 'STS 2',
            'sumatif_field' => 'sts_2',
        ],
        '9M4' => [
            'label' => 'Blok 9M4 (Semester Genap)',
            'semester' => 'genap',
            'nh_key' => 'NH 9M4',
            'sumatif_key' => 'SAT',
            'sumatif_field' => 'sat',
        ],
    ];

    public const LEGACY_AH_COLUMNS = [
        'AH 1', 'AH 2', 'STS 1', 'AH 3', 'AH 4', 'SAS',
        'AH 5', 'AH 6', 'STS 2', 'AH 7', 'AH 8', 'SAT',
    ];

    /**
     * Tentukan periode target (9M1..9M4) dari sebuah TP Mapel Pilihan.
     */
    public function resolveTpPeriode(MapelPilihanTp $tp, ?int $semGenapId = null): string
    {
        if (!empty($tp->target_periode) && isset(self::PERIOD_CONFIG[$tp->target_periode])) {
            return $tp->target_periode;
        }

        if (!empty($tp->kode_ah)) {
            $mapped = match (strtoupper(trim($tp->kode_ah))) {
                'AH 1', 'AH 2', 'AH1', 'AH2' => '9M1',
                'AH 3', 'AH 4', 'AH3', 'AH4' => '9M2',
                'AH 5', 'AH 6', 'AH5', 'AH6' => '9M3',
                'AH 7', 'AH 8', 'AH7', 'AH8' => '9M4',
                default => null,
            };
            if ($mapped !== null) {
                return $mapped;
            }
        }

        if ($semGenapId && (int) $tp->semester_id === (int) $semGenapId) {
            return '9M3';
        }

        return '9M1';
    }

    /**
     * Peta ID TP => column_key unik (disambiguasi jika ada kode_tp sama lintas periode/duplikat).
     *
     * @return array<int, string>
     */
    public function buildTpColumnKeyMap(Collection $allTps, ?int $semGenapId = null): array
    {
        $ordered = $this->sortTps($allTps);

        $codeCounts = [];
        $codePeriodCounts = [];
        foreach ($ordered as $tp) {
            $normCode = strtolower(trim((string) $tp->kode_tp));
            $periode = $this->resolveTpPeriode($tp, $semGenapId);
            $codeCounts[$normCode] = ($codeCounts[$normCode] ?? 0) + 1;
            $codePeriodCounts[$normCode . '|' . $periode] = ($codePeriodCounts[$normCode . '|' . $periode] ?? 0) + 1;
        }

        $keyMap = [];
        foreach ($ordered as $tp) {
            $baseCode = trim((string) $tp->kode_tp) ?: ('TP ' . $tp->id);
            $normCode = strtolower($baseCode);
            $periode = $this->resolveTpPeriode($tp, $semGenapId);

            if (($codeCounts[$normCode] ?? 0) <= 1) {
                $keyMap[$tp->id] = $baseCode;
            } elseif (($codePeriodCounts[$normCode . '|' . $periode] ?? 0) <= 1) {
                $keyMap[$tp->id] = "{$baseCode} ({$periode})";
            } else {
                $keyMap[$tp->id] = "{$baseCode} ({$periode}) [TP:{$tp->id}]";
            }
        }

        return $keyMap;
    }

    /**
     * Struktur kolom terkelompok per periode 9M1..9M4 untuk modal & exporter.
     */
    public function getColumnGroups(Collection $allTps, ?int $semGenapId = null): array
    {
        $keyMap = $this->buildTpColumnKeyMap($allTps, $semGenapId);
        $sortedTps = $this->sortTps($allTps);

        $groups = [];
        foreach (self::PERIOD_CONFIG as $pKey => $cfg) {
            $periodTps = $sortedTps
                ->filter(fn ($tp) => $this->resolveTpPeriode($tp, $semGenapId) === $pKey)
                ->map(fn ($tp) => [
                    'id' => $tp->id,
                    'kode_tp' => $tp->kode_tp,
                    'column_key' => $keyMap[$tp->id] ?? trim((string) $tp->kode_tp),
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'lingkup_materi' => $tp->lingkup_materi,
                    'kode_ah' => $tp->kode_ah,
                ])
                ->values()
                ->all();

            $groups[$pKey] = [
                'label' => $cfg['label'],
                'semester' => $cfg['semester'],
                'tps' => $periodTps,
                'nh_key' => $cfg['nh_key'],
                'sumatif_key' => $cfg['sumatif_key'],
            ];
        }

        return $groups;
    }

    /**
     * Daftar kolom berdasarkan preset cakupan (periode_aktif, ganjil, genap, semua).
     *
     * @return array<int, string>
     */
    public function getColumnsByScope(
        Collection $allTps,
        string $scope = 'periode_aktif',
        ?string $activePeriode = '9M1',
        ?int $semGenapId = null
    ): array {
        $periods = match ($scope) {
            'periode_aktif' => [isset(self::PERIOD_CONFIG[$activePeriode]) ? $activePeriode : '9M1'],
            'ganjil' => ['9M1', '9M2'],
            'genap' => ['9M3', '9M4'],
            default => ['9M1', '9M2', '9M3', '9M4'],
        };

        $groups = $this->getColumnGroups($allTps, $semGenapId);
        $columns = [];
        foreach ($periods as $pKey) {
            $group = $groups[$pKey];
            foreach ($group['tps'] as $tpItem) {
                $columns[] = $tpItem['column_key'];
            }
            $columns[] = $group['nh_key'];
            $columns[] = $group['sumatif_key'];
        }

        return $columns;
    }

    /**
     * Bangun Spreadsheet template Excel Mapel Pilihan dengan nilai eksisting terisi (pre-filled).
     */
    public function buildSpreadsheet(
        MapelPilihan $mapil,
        Collection $siswas,
        Collection $allTps,
        array $selectedColumns,
        array $tpScores = [],
        array $nhData = [],
        array $sumatifData = [],
        ?int $semGenapId = null
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Nilai Mapil');

        $kkm = $mapil->kkm_default ?? 75;
        $guruNama = $mapil->guru?->nama_lengkap ?? '-';

        $sheet->setCellValue('A1', 'FORMAT IMPORT NILAI MAPEL PILIHAN - SIRAGA');
        $sheet->setCellValue('A2', "Mapel Pilihan: {$mapil->nama} ({$mapil->kode}) | KKM: {$kkm} | Guru: {$guruNama}");
        $sheet->setCellValue('A3', 'Catatan: Jangan mengubah header kolom. Nilai yang sudah tersimpan ditampilkan otomatis; kosongkan sel jika tidak ingin mengubah nilai lama.');

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(10);
        $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');

        $columns = !empty($selectedColumns)
            ? array_values($selectedColumns)
            : $this->getColumnsByScope($allTps, 'semua', null, $semGenapId);

        $headers = array_merge(['No', 'NISN', 'Nama Siswa', 'Rombel'], $columns);
        $tpByKey = $this->indexTpsByColumnKey($allTps, $semGenapId);

        // Header tabel pada baris 5 + komentar deskriptif
        $colIdx = 1;
        $colMetas = [];
        foreach ($headers as $idx => $headerText) {
            $sheet->setCellValueExplicit([$colIdx, 5], (string) $headerText, DataType::TYPE_STRING);

            if ($idx >= 4) {
                $meta = $this->resolveColumn((string) $headerText, $allTps, null, $semGenapId);
                $colMetas[$colIdx] = $meta;
                $this->attachHeaderComment($sheet, $colIdx, (string) $headerText, $meta, $tpByKey, $semGenapId);
            }

            $colIdx++;
        }

        $lastColLetter = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A5:{$lastColLetter}5")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E40AF'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '94A3B8'],
                ],
            ],
        ]);

        // Baris data siswa mulai baris 6
        $rowIdx = 6;
        $no = 1;
        foreach ($siswas as $siswa) {
            $sId = $siswa->id;
            $sheet->setCellValue("A{$rowIdx}", $no++);

            $nisVal = $siswa->nisn ?: $siswa->nipd ?: '';
            $sheet->setCellValueExplicit("B{$rowIdx}", (string) $nisVal, DataType::TYPE_STRING);
            $sheet->setCellValue("C{$rowIdx}", $siswa->nama);
            $sheet->setCellValue("D{$rowIdx}", $siswa->rombel?->nama ?? '-');

            for ($c = 5; $c <= count($headers); $c++) {
                $val = $this->extractExistingCellValue(
                    $colMetas[$c] ?? null,
                    $sId,
                    $tpScores,
                    $nhData,
                    $sumatifData
                );
                $sheet->setCellValue([$c, $rowIdx], $val);
                $sheet->getStyle([$c, $rowIdx])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            if ($rowIdx % 2 === 0) {
                $sheet->getStyle("A{$rowIdx}:{$lastColLetter}{$rowIdx}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F8FAFC');
            }

            $rowIdx++;
        }

        $lastRow = max($rowIdx - 1, 6);
        $sheet->getStyle("A5:{$lastColLetter}{$lastRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('CBD5E1');

        $sheet->getStyle("A6:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D6:D{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        for ($i = 1; $i <= count($headers); $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $width = match ($i) {
                1 => 6,
                2 => 16,
                3 => 30,
                4 => 16,
                default => 13,
            };
            $sheet->getColumnDimension($colLetter)->setWidth($width);
        }

        return $spreadsheet;
    }

    /**
     * Download template Excel sebagai StreamedResponse.
     */
    public function downloadResponse(
        MapelPilihan $mapil,
        Collection $siswas,
        Collection $allTps,
        array $selectedColumns,
        array $tpScores = [],
        array $nhData = [],
        array $sumatifData = [],
        ?int $semGenapId = null
    ): StreamedResponse {
        $spreadsheet = $this->buildSpreadsheet(
            $mapil,
            $siswas,
            $allTps,
            $selectedColumns,
            $tpScores,
            $nhData,
            $sumatifData,
            $semGenapId
        );

        $cleanKode = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $mapil->kode);
        $filename = "Format_Nilai_Mapil_{$cleanKode}_" . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Identifikasi kolom Excel Mapel Pilihan (TP, NH, Sumatif, atau Legacy AH).
     */
    public function resolveColumn(
        string $rawHeader,
        Collection $allTps,
        ?string $activePeriode = null,
        ?int $semGenapId = null
    ): ?array {
        $rawTrimmed = trim($rawHeader);
        $clean = $this->normalizeHeader($rawTrimmed);

        if ($clean === '' || in_array($clean, ['no', 'nis', 'nipd', 'nisn', 'nomorinduk', 'nama', 'namasiswa', 'pesertadidik', 'rombel', 'kelas'], true)) {
            return null;
        }

        $keyMap = $this->buildTpColumnKeyMap($allTps, $semGenapId);

        // 1a. Eksplisit ID TP ([TP:12] atau tp_12)
        if (preg_match('/(?:\[tp:|tp_?)(\d+)/i', $rawTrimmed, $m)) {
            $matched = $allTps->firstWhere('id', (int) $m[1]);
            if ($matched) {
                return $this->makeTpMeta($matched, $keyMap[$matched->id] ?? $matched->kode_tp, $semGenapId);
            }
        }

        // 1b. Kecocokan tepat dengan column_key disambiguasi (mis. 'TP 1 (9M1)')
        foreach ($allTps as $tp) {
            $colKey = $keyMap[$tp->id] ?? trim((string) $tp->kode_tp);
            if ($this->normalizeHeader($colKey) === $clean || strcasecmp(trim($colKey), $rawTrimmed) === 0) {
                return $this->makeTpMeta($tp, $colKey, $semGenapId);
            }
        }

        // 1c. Kecocokan kode_tp persis
        $exactMatches = $allTps->filter(function ($tp) use ($clean, $rawTrimmed) {
            $normTp = $this->normalizeHeader((string) $tp->kode_tp);
            return $normTp === $clean || strcasecmp(trim((string) $tp->kode_tp), $rawTrimmed) === 0;
        });

        $matchedTp = $this->pickCandidateTp($exactMatches, $rawTrimmed, $activePeriode, $semGenapId);

        // 1d. Prefiks kode TP (mis. 'TP 1: Mengenal...')
        if (!$matchedTp && preg_match('/^(?:tp|tujuan\s*pembelajaran)[\s_-]*(\d+)/i', $rawTrimmed, $m)) {
            $num = (int) $m[1];
            $candidates = $allTps->filter(function ($tp) use ($num) {
                preg_match('/\d+/', (string) $tp->kode_tp, $cm);
                return (isset($cm[0]) && (int) $cm[0] === $num) || ((int) $tp->urutan === $num);
            });
            $matchedTp = $this->pickCandidateTp($candidates, $rawTrimmed, $activePeriode, $semGenapId);
        }

        if ($matchedTp) {
            $colKey = $keyMap[$matchedTp->id] ?? trim((string) $matchedTp->kode_tp);
            return $this->makeTpMeta($matchedTp, $colKey, $semGenapId);
        }

        // 2. Nilai Harian (NH)
        if (preg_match('/^(?:nh|nilai\s*harian|harian)(?:[\s_-]*\(?([1-4]|9m[1-4]|nh)\)?)?$/i', $rawTrimmed, $m)) {
            $p = $activePeriode ?: '9M1';
            if (!empty($m[1]) && strtoupper($m[1]) !== 'NH') {
                $rawP = strtoupper($m[1]);
                $p = in_array($rawP, ['1', '2', '3', '4'], true) ? "9M{$rawP}" : $rawP;
            }
            return [
                'type' => 'nh',
                'key' => "NH {$p}",
                'target_periode' => $p,
                'semester' => in_array($p, ['9M3', '9M4'], true) ? 'genap' : 'ganjil',
            ];
        }

        // 3. Sumatif (STS 1, SAS, STS 2, SAT)
        if (preg_match('/^(?:sts|pts)[\s_-]*1?$/i', $clean) || in_array($clean, ['sumatiftengah1', 'sumatiftengahsemester1'], true)) {
            return ['type' => 'sumatif', 'key' => 'STS 1', 'target_periode' => '9M1', 'field' => 'sts_1', 'semester' => 'ganjil'];
        }
        if (preg_match('/^(?:sas|pas)[\s_-]*1?$/i', $clean) || in_array($clean, ['sumatifakhir1', 'sumatifakhirsemester1'], true)) {
            return ['type' => 'sumatif', 'key' => 'SAS', 'target_periode' => '9M2', 'field' => 'sas', 'semester' => 'ganjil'];
        }
        if (preg_match('/^(?:sts|pts)[\s_-]*2$/i', $clean) || in_array($clean, ['sumatiftengah2', 'sumatiftengahsemester2'], true)) {
            return ['type' => 'sumatif', 'key' => 'STS 2', 'target_periode' => '9M3', 'field' => 'sts_2', 'semester' => 'genap'];
        }
        if (preg_match('/^(?:sat|pat|sas2|pas2)[\s_-]*2?$/i', $clean) || in_array($clean, ['sumatifakhirtahun', 'sumatifakhir2'], true)) {
            return ['type' => 'sumatif', 'key' => 'SAT', 'target_periode' => '9M4', 'field' => 'sat', 'semester' => 'genap'];
        }

        // 4. Legacy AH 1..AH 8
        if (preg_match('/^ah([1-8])$/i', $clean, $m)) {
            $num = (int) $m[1];
            return [
                'type' => 'ah',
                'key' => "AH {$num}",
                'ah_code' => "AH {$num}",
                'semester' => $num <= 4 ? 'ganjil' : 'genap',
            ];
        }

        return null;
    }

    /**
     * Baca dan validasi file Excel untuk pratinjau sebelum disimpan.
     */
    public function validateAndParse(
        string $filePath,
        MapelPilihan $mapil,
        Collection $siswas,
        Collection $allTps,
        array $allowedColumns = [],
        ?string $activePeriode = null,
        ?int $semGenapId = null
    ): array {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
        } catch (\Throwable $e) {
            $reader = IOFactory::createReader('Xls');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
        }

        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        $headerInfo = $this->findHeaderRow($sheet, $highestRow, $highestColIndex);
        if ($headerInfo === null) {
            return $this->emptyParseError('Header kolom NISN / Nama Siswa tidak ditemukan pada berkas Excel. Pastikan menggunakan format template yang disediakan.');
        }

        [$headerRow, $nisColIndex, $namaColIndex] = $headerInfo;
        $scoreColIndices = [];

        for ($c = 1; $c <= $highestColIndex; $c++) {
            $rawHeader = trim((string) $sheet->getCell([$c, $headerRow])->getValue());
            if ($rawHeader === '') {
                continue;
            }

            $meta = $this->resolveColumn($rawHeader, $allTps, $activePeriode, $semGenapId);
            if (!$meta) {
                continue;
            }

            $isAllowed = empty($allowedColumns)
                || $meta['type'] === 'ah'
                || in_array($meta['key'], $allowedColumns, true)
                || in_array($rawHeader, $allowedColumns, true)
                || (isset($meta['tp_kode']) && in_array($meta['tp_kode'], $allowedColumns, true));

            if ($isAllowed) {
                $scoreColIndices[$c] = $meta;
            }
        }

        if (empty($scoreColIndices)) {
            return $this->emptyParseError('Tidak ada kolom nilai (TP, NH, Sumatif, atau AH) yang cocok untuk diimpor.');
        }

        // Indeks siswa anggota aktif Mapel Pilihan ini
        $byNisn = [];
        $byNipd = [];
        $byNama = [];
        foreach ($siswas as $siswa) {
            if (!empty($siswa->nisn)) {
                $byNisn[trim((string) $siswa->nisn)] = $siswa;
            }
            if (!empty($siswa->nipd)) {
                $byNipd[trim((string) $siswa->nipd)] = $siswa;
            }
            $byNama[strtolower(trim((string) $siswa->nama))] = $siswa;
        }

        $validRows = [];
        $errors = [];
        $warnings = [];
        $totalProcessedRows = 0;

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $rawNis = $nisColIndex ? trim((string) $sheet->getCell([$nisColIndex, $r])->getValue()) : '';
            $cleanNis = ltrim($rawNis, "'");
            $rawNama = $namaColIndex ? trim((string) $sheet->getCell([$namaColIndex, $r])->getValue()) : '';

            $hasAnyScore = false;
            foreach ($scoreColIndices as $c => $meta) {
                if (trim((string) $sheet->getCell([$c, $r])->getValue()) !== '') {
                    $hasAnyScore = true;
                    break;
                }
            }

            if ($cleanNis === '' && $rawNama === '') {
                if ($hasAnyScore) {
                    $errors[] = "Baris {$r}: Kolom NISN dan Nama Siswa kosong padahal terdapat nilai. Baris dilewati.";
                }
                continue;
            }

            $totalProcessedRows++;

            $siswa = ($cleanNis !== '' ? ($byNisn[$cleanNis] ?? $byNipd[$cleanNis] ?? null) : null)
                ?? ($rawNama !== '' ? ($byNama[strtolower($rawNama)] ?? null) : null);

            if (!$siswa) {
                $ident = trim(implode(' / ', array_filter([$cleanNis, $rawNama])));
                $errors[] = "Baris {$r}: Siswa ({$ident}) bukan anggota aktif {$mapil->nama}. Baris dilewati.";
                continue;
            }

            $rowScores = [];
            foreach ($scoreColIndices as $c => $meta) {
                $colKey = $meta['key'];
                $cellVal = $sheet->getCell([$c, $r])->getValue();

                if ($cellVal === null || trim((string) $cellVal) === '') {
                    continue;
                }

                $numericVal = str_replace(',', '.', trim((string) $cellVal));
                if (!is_numeric($numericVal)) {
                    $warnings[] = "Baris {$r} ({$siswa->nama}): Nilai {$colKey} ('{$cellVal}') bukan angka valid, dilewati.";
                    continue;
                }

                $scoreFloat = (float) $numericVal;
                if ($scoreFloat < 0 || $scoreFloat > 100) {
                    $warnings[] = "Baris {$r} ({$siswa->nama}): Nilai {$colKey} ({$scoreFloat}) di luar skala 0 s.d 100, dilewati.";
                    continue;
                }

                $rowScores[$colKey] = $scoreFloat;
            }

            if (!empty($rowScores)) {
                $validRows[] = [
                    'baris' => $r,
                    'siswa_id' => $siswa->id,
                    'nama' => $siswa->nama,
                    'nis' => $siswa->nisn ?: $siswa->nipd ?: $cleanNis,
                    'rombel_nama' => $siswa->rombel?->nama ?? '-',
                    'scores' => $rowScores,
                ];
            }
        }

        $columnMetas = [];
        $detectedColumns = [];
        foreach ($scoreColIndices as $meta) {
            if (!isset($columnMetas[$meta['key']])) {
                $columnMetas[$meta['key']] = $meta;
                $detectedColumns[] = $meta['key'];
            }
        }

        return [
            'success' => count($validRows) > 0,
            'total_rows' => $totalProcessedRows,
            'valid_count' => count($validRows),
            'error_count' => count($errors),
            'warning_count' => count($warnings),
            'detected_columns' => $detectedColumns,
            'column_metas' => $columnMetas,
            'valid_rows' => $validRows,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Simpan baris nilai tervalidasi ke database dan hitung ulang rekap Mapel Pilihan.
     */
    public function commitImport(
        array $validRows,
        array $columnMetas,
        MapelPilihan $mapil,
        Collection $allTps,
        ?int $semGanjilId,
        ?int $semGenapId
    ): array {
        $tpsById = $allTps->keyBy('id');
        $tpsByAh = $allTps->groupBy('kode_ah');
        $updatedCells = 0;

        DB::transaction(function () use ($validRows, $columnMetas, $mapil, $tpsById, $tpsByAh, $semGanjilId, $semGenapId, &$updatedCells) {
            foreach ($validRows as $row) {
                $siswaId = (int) $row['siswa_id'];

                foreach ($row['scores'] as $colKey => $val) {
                    $meta = $columnMetas[$colKey] ?? null;
                    if (!$meta) {
                        continue;
                    }

                    if ($meta['type'] === 'tp') {
                        $tp = $tpsById->get((int) $meta['tp_id']);
                        if (!$tp) {
                            continue;
                        }
                        $this->upsertFormatifTp($mapil->id, $siswaId, $tp, (float) $val);
                        $updatedCells++;
                    } elseif ($meta['type'] === 'ah') {
                        $ahCode = $meta['ah_code'];
                        $matchingTps = $tpsByAh->get($ahCode, collect());

                        if ($matchingTps->isNotEmpty()) {
                            foreach ($matchingTps as $tp) {
                                $this->upsertFormatifTp($mapil->id, $siswaId, $tp, (float) $val);
                            }
                        } else {
                            $semId = ($meta['semester'] ?? 'ganjil') === 'genap'
                                ? ($semGenapId ?? $semGanjilId)
                                : ($semGanjilId ?? $semGenapId);
                            if ($semId) {
                                NilaiMapelPilihanFormatif::updateOrCreate(
                                    [
                                        'mapel_pilihan_id' => $mapil->id,
                                        'siswa_id' => $siswaId,
                                        'semester_id' => $semId,
                                        'kode_ah' => $ahCode,
                                    ],
                                    [
                                        'mapel_pilihan_tp_id' => null,
                                        'nilai' => (float) $val,
                                    ]
                                );
                            }
                        }
                        $updatedCells++;
                    } elseif ($meta['type'] === 'nh') {
                        NilaiMapelPilihanHarian::updateOrCreate(
                            [
                                'mapel_pilihan_id' => $mapil->id,
                                'siswa_id' => $siswaId,
                                'target_periode' => $meta['target_periode'],
                            ],
                            ['nilai' => (float) $val]
                        );
                        $updatedCells++;
                    } elseif ($meta['type'] === 'sumatif') {
                        $semId = ($meta['semester'] ?? 'ganjil') === 'genap'
                            ? ($semGenapId ?? $semGanjilId)
                            : ($semGanjilId ?? $semGenapId);

                        if ($semId) {
                            $sumatif = NilaiMapelPilihanSumatif::firstOrNew([
                                'mapel_pilihan_id' => $mapil->id,
                                'siswa_id' => $siswaId,
                                'semester_id' => $semId,
                            ]);
                            $sumatif->{$meta['field']} = (float) $val;
                            $sumatif->save();
                            $updatedCells++;
                        }
                    }
                }
            }
        });

        $scoreService = app(MapelPilihanScoreService::class);
        foreach (array_filter([$semGanjilId, $semGenapId]) as $semId) {
            $sem = Semester::find($semId);
            if ($sem) {
                $scoreService->calculateAndSaveRekap($mapil, $sem);
            }
        }

        return [
            'imported_students' => count($validRows),
            'updated_cells' => $updatedCells,
        ];
    }

    private function upsertFormatifTp(int $mapilId, int $siswaId, MapelPilihanTp $tp, float $val): void
    {
        // Klaim record legacy (mapel_pilihan_tp_id null dengan kode_ah sama) bila ada agar tidak bentrok uk_nmf_siswa_ah.
        if (!empty($tp->kode_ah)) {
            $orphan = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapilId)
                ->where('siswa_id', $siswaId)
                ->where('semester_id', $tp->semester_id)
                ->where('kode_ah', $tp->kode_ah)
                ->whereNull('mapel_pilihan_tp_id')
                ->first();

            if ($orphan) {
                $orphan->update([
                    'mapel_pilihan_tp_id' => $tp->id,
                    'nilai' => $val,
                ]);
                return;
            }
        }

        $kodeAhToStore = $tp->kode_ah;
        if (!empty($kodeAhToStore)) {
            $conflictExists = NilaiMapelPilihanFormatif::where('mapel_pilihan_id', $mapilId)
                ->where('siswa_id', $siswaId)
                ->where('semester_id', $tp->semester_id)
                ->where('kode_ah', $kodeAhToStore)
                ->where('mapel_pilihan_tp_id', '!=', $tp->id)
                ->exists();
            if ($conflictExists) {
                $kodeAhToStore = null;
            }
        }

        NilaiMapelPilihanFormatif::updateOrCreate(
            [
                'mapel_pilihan_id' => $mapilId,
                'siswa_id' => $siswaId,
                'mapel_pilihan_tp_id' => $tp->id,
            ],
            [
                'semester_id' => $tp->semester_id,
                'kode_ah' => $kodeAhToStore,
                'nilai' => $val,
            ]
        );
    }

    private function sortTps(Collection $allTps): Collection
    {
        return $allTps->sort(function ($a, $b) {
            return ((int) ($a->urutan ?? 0) <=> (int) ($b->urutan ?? 0))
                ?: ((int) $a->id <=> (int) $b->id);
        })->values();
    }

    private function normalizeHeader(string $raw): string
    {
        return strtolower(str_replace([' ', '_', '-', '(', ')', '[', ']', ':', '.', ','], '', trim($raw)));
    }

    private function makeTpMeta(MapelPilihanTp $tp, string $colKey, ?int $semGenapId): array
    {
        $periode = $this->resolveTpPeriode($tp, $semGenapId);

        return [
            'type' => 'tp',
            'key' => $colKey,
            'tp_id' => $tp->id,
            'tp_kode' => trim((string) $tp->kode_tp),
            'target_periode' => $periode,
            'semester_id' => $tp->semester_id,
        ];
    }

    private function pickCandidateTp(Collection $candidates, string $rawHeader, ?string $activePeriode, ?int $semGenapId): ?MapelPilihanTp
    {
        if ($candidates->isEmpty()) {
            return null;
        }
        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        if (preg_match('/9M[1-4]/i', $rawHeader, $pm)) {
            $targetP = strtoupper($pm[0]);
            $matched = $candidates->first(fn ($tp) => $this->resolveTpPeriode($tp, $semGenapId) === $targetP);
            if ($matched) {
                return $matched;
            }
        }

        if ($activePeriode) {
            $matched = $candidates->first(fn ($tp) => $this->resolveTpPeriode($tp, $semGenapId) === $activePeriode);
            if ($matched) {
                return $matched;
            }
        }

        return $candidates->first();
    }

    private function indexTpsByColumnKey(Collection $allTps, ?int $semGenapId): Collection
    {
        $keyMap = $this->buildTpColumnKeyMap($allTps, $semGenapId);
        $indexed = collect();
        foreach ($allTps as $tp) {
            $key = $keyMap[$tp->id] ?? trim((string) $tp->kode_tp);
            $indexed->put($key, $tp);
        }

        return $indexed;
    }

    private function attachHeaderComment($sheet, int $colIdx, string $headerText, ?array $meta, Collection $tpByKey, ?int $semGenapId): void
    {
        if (!$meta) {
            return;
        }

        if ($meta['type'] === 'tp') {
            $tp = $tpByKey->get($meta['key']);
            if ($tp) {
                $periode = $this->resolveTpPeriode($tp, $semGenapId);
                $text = "Tujuan Pembelajaran: {$tp->kode_tp}\n{$tp->deskripsi_tp}";
                if (!empty($tp->lingkup_materi)) {
                    $text .= "\nLingkup: {$tp->lingkup_materi}";
                }
                $text .= "\nPeriode: {$periode}";

                $sheet->getComment([$colIdx, 5])
                    ->setAuthor('SIRAGA')
                    ->setWidth('260pt')
                    ->setHeight('65pt')
                    ->getText()
                    ->createTextRun($text);
            }
        } elseif ($meta['type'] === 'nh') {
            $sheet->getComment([$colIdx, 5])
                ->setAuthor('SIRAGA')
                ->setWidth('220pt')
                ->setHeight('45pt')
                ->getText()
                ->createTextRun("Nilai Harian ({$headerText}): Skala 0-100, default 100. Kosongkan jika ingin mempertahankan nilai lama.");
        } elseif ($meta['type'] === 'sumatif') {
            $sumLabel = match ($meta['key']) {
                'STS 1' => 'Sumatif Tengah Semester 1',
                'SAS' => 'Sumatif Akhir Semester',
                'STS 2' => 'Sumatif Tengah Semester 2',
                'SAT' => 'Sumatif Akhir Tahun',
                default => 'Asesmen Sumatif',
            };
            $sheet->getComment([$colIdx, 5])
                ->setAuthor('SIRAGA')
                ->setWidth('220pt')
                ->setHeight('45pt')
                ->getText()
                ->createTextRun("Nilai {$sumLabel} (Skala 0-100).");
        }
    }

    private function extractExistingCellValue(?array $meta, int $siswaId, array $tpScores, array $nhData, array $sumatifData): float|string
    {
        if (!$meta) {
            return '';
        }

        $val = match ($meta['type']) {
            'tp' => $tpScores[$siswaId][$meta['tp_id']] ?? null,
            'nh' => $nhData[$siswaId][$meta['target_periode']] ?? null,
            'sumatif' => $sumatifData[$siswaId][$meta['target_periode']] ?? null,
            default => null,
        };

        return ($val !== null && $val !== '' && is_numeric($val)) ? (float) $val : '';
    }

    private function findHeaderRow($sheet, int $highestRow, int $highestColIndex): ?array
    {
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            $nisCol = null;
            $namaCol = null;

            for ($c = 1; $c <= $highestColIndex; $c++) {
                $valLower = strtolower(str_replace([' ', '_', '-'], '', trim((string) $sheet->getCell([$c, $r])->getValue())));
                if ($nisCol === null && in_array($valLower, ['nis', 'nipd', 'nisn', 'nomorinduk'], true)) {
                    $nisCol = $c;
                } elseif ($namaCol === null && in_array($valLower, ['nama', 'namasiswa', 'pesertadidik'], true)) {
                    $namaCol = $c;
                }
            }

            if ($nisCol !== null || $namaCol !== null) {
                return [$r, $nisCol, $namaCol];
            }
        }

        return null;
    }

    private function emptyParseError(string $message): array
    {
        return [
            'success' => false,
            'total_rows' => 0,
            'valid_count' => 0,
            'error_count' => 1,
            'warning_count' => 0,
            'detected_columns' => [],
            'column_metas' => [],
            'valid_rows' => [],
            'errors' => [$message],
            'warnings' => [],
        ];
    }
}
