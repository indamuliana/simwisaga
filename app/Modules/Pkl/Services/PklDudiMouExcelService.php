<?php

namespace App\Modules\Pkl\Services;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Pkl\Models\PklDudi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PklDudiMouExcelService
{
    public static function columns(): array
    {
        return [
            'NAMA PERUSAHAAN',
            'Ruang lingkup',
            'KOMPETENSI KEAHLIAN',
            'ALAMAT PERUSAHAAN',
            'Nama PIC',
            'Jabatan PIC',
            'Kontak PIC',
            'Tahun pertama kali MoU',
            'Tanggal MoU',
            'Tahun Habis MoU',
        ];
    }

    public function buildTemplateSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data DUDI MoU');

        $headers = self::columns();
        foreach ($headers as $idx => $label) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1) . '1';
            $sheet->setCellValue($cell, $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastCol}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE2E8F0');
        $sheet->getStyle("A1:{$lastCol}1")->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $jurusans = Jurusan::where('is_active', true)->orderBy('id')->get();
        $exampleJur = $jurusans->take(2)->pluck('kode')->implode(', ') ?: 'TJKT, PPLG';

        $example = [
            'PT Contoh Mitra Nusantara',
            PklDudi::RUANG_LINGKUP_OPTIONS['penyelarasan_kurikulum'] . '; ' . PklDudi::RUANG_LINGKUP_OPTIONS['pkl_magang'],
            $exampleJur,
            'Jl. Raya Contoh No. 123, Garut',
            'Budi Santoso',
            'HRD Manager',
            '081234567890',
            2021,
            '2025-07-01',
            2028,
        ];

        foreach ($example as $idx => $val) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            if ($idx === 6) {
                $sheet->setCellValueExplicit("{$col}2", (string) $val, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue("{$col}2", $val);
            }
        }

        $this->applyColumnWidths($sheet);
        $sheet->getStyle('B2')->getAlignment()->setWrapText(true);
        $sheet->getStyle('D2')->getAlignment()->setWrapText(true);

        // Sheet 2: Panduan Pengisian
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Panduan');
        $guide->setCellValue('A1', 'PANDUAN PENGISIAN DATA DUDI / MoU');
        $guide->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $guide->setCellValue('A3', 'Pilihan Ruang Lingkup (pisahkan dengan titik koma ";")');
        $guide->getStyle('A3')->getFont()->setBold(true);
        $r = 4;
        foreach (PklDudi::RUANG_LINGKUP_OPTIONS as $key => $label) {
            $guide->setCellValue("A{$r}", $label);
            $guide->setCellValue("B{$r}", $key);
            $r++;
        }

        $r += 1;
        $guide->setCellValue("A{$r}", 'Kode Kompetensi Keahlian / Jurusan (pisahkan dengan koma ",")');
        $guide->getStyle("A{$r}")->getFont()->setBold(true);
        $r++;
        foreach ($jurusans as $jur) {
            $guide->setCellValue("A{$r}", $jur->kode);
            $guide->setCellValue("B{$r}", $jur->nama);
            $r++;
        }

        $r += 1;
        $guide->setCellValue("A{$r}", 'Format Tanggal MoU: YYYY-MM-DD (contoh: 2025-07-01)');
        $r++;
        $guide->setCellValue("A{$r}", 'Format Tahun: 4 digit angka (contoh: 2026). Hapus baris contoh pada Sheet 1 sebelum impor.');

        $guide->getColumnDimension('A')->setWidth(72);
        $guide->getColumnDimension('B')->setWidth(36);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function buildExportSpreadsheet(Collection $dudis): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data DUDI MoU');

        $headers = self::columns();
        foreach ($headers as $idx => $label) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1) . '1';
            $sheet->setCellValue($cell, $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastCol}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE2E8F0');
        $sheet->getStyle("A1:{$lastCol}1")->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $rowNum = 2;
        foreach ($dudis as $dudi) {
            $dudi->loadMissing('jurusans');
            $scopeText = implode('; ', $dudi->ruang_lingkup_labels);
            $jurText = $dudi->jurusans->pluck('kode')->implode(', ');

            $sheet->setCellValue("A{$rowNum}", (string) $dudi->nama);
            $sheet->setCellValue("B{$rowNum}", $scopeText);
            $sheet->setCellValue("C{$rowNum}", $jurText);
            $sheet->setCellValue("D{$rowNum}", (string) ($dudi->alamat ?? ''));
            $sheet->setCellValue("E{$rowNum}", (string) ($dudi->kontak_nama ?? ''));
            $sheet->setCellValue("F{$rowNum}", (string) ($dudi->pic_jabatan ?? ''));
            $sheet->setCellValueExplicit("G{$rowNum}", (string) ($dudi->kontak_telepon ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("H{$rowNum}", $dudi->tahun_pertama_mou ?: '');
            $sheet->setCellValue("I{$rowNum}", $dudi->tanggal_mou ? $dudi->tanggal_mou->format('Y-m-d') : '');
            $sheet->setCellValue("J{$rowNum}", $dudi->tahun_habis_mou ?: '');

            $sheet->getStyle("B{$rowNum}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("D{$rowNum}")->getAlignment()->setWrapText(true);
            $rowNum++;
        }

        $this->applyColumnWidths($sheet);

        return $spreadsheet;
    }

    public function previewImport(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheet(0);
        $rawRows = $sheet->toArray(null, true, false, false);

        if (count($rawRows) < 2) {
            return [
                'rows' => [],
                'summary' => ['total' => 0, 'new' => 0, 'update' => 0, 'warnings' => 0],
                'errors' => ['File Excel kosong atau tidak memiliki baris data di bawah header.'],
            ];
        }

        $headerRow = $rawRows[0];
        $colMap = $this->resolveHeaderMap($headerRow);

        if (! isset($colMap['nama'])) {
            return [
                'rows' => [],
                'summary' => ['total' => 0, 'new' => 0, 'update' => 0, 'warnings' => 0],
                'errors' => ['Kolom wajib "NAMA PERUSAHAAN" tidak ditemukan pada baris header pertama.'],
            ];
        }

        $jurusans = Jurusan::all();
        $jurLookup = [];
        foreach ($jurusans as $jur) {
            $jurLookup[mb_strtolower(trim((string) $jur->kode))] = $jur;
            if (is_array($jur->kode_alias)) {
                foreach ($jur->kode_alias as $alias) {
                    $a = mb_strtolower(trim((string) $alias));
                    if ($a !== '') {
                        $jurLookup[$a] = $jur;
                    }
                }
            }
        }

        $existingByName = PklDudi::all()->keyBy(fn (PklDudi $d) => mb_strtolower(trim($d->nama)));

        $rows = [];
        $newCount = 0;
        $updateCount = 0;
        $warningCount = 0;

        for ($i = 1; $i < count($rawRows); $i++) {
            $raw = $rawRows[$i];
            $nama = $this->cellString($raw, $colMap['nama'] ?? null);
            if ($nama === '') {
                continue;
            }

            $warnings = [];
            $ruangLingkupRaw = $this->cellString($raw, $colMap['ruang_lingkup'] ?? null);
            $ruangLingkup = $ruangLingkupRaw !== '' ? PklDudi::parseRuangLingkupFromText($ruangLingkupRaw) : [];
            if ($ruangLingkupRaw !== '' && empty($ruangLingkup)) {
                $warnings[] = 'Ruang lingkup tidak dikenali';
            }

            $jurusanRaw = $this->cellString($raw, $colMap['kompetensi_keahlian'] ?? null);
            $jurusanIds = [];
            $jurusanKodes = [];
            if ($jurusanRaw !== '') {
                $tokens = preg_split('/[,;\/|]+/', $jurusanRaw) ?: [];
                $unknown = [];
                foreach ($tokens as $tok) {
                    $clean = mb_strtolower(trim($tok));
                    if ($clean === '') {
                        continue;
                    }
                    if (isset($jurLookup[$clean])) {
                        $j = $jurLookup[$clean];
                        if (! in_array($j->id, $jurusanIds, true)) {
                            $jurusanIds[] = (int) $j->id;
                            $jurusanKodes[] = (string) $j->kode;
                        }
                    } else {
                        $unknown[] = trim($tok);
                    }
                }
                if (! empty($unknown)) {
                    $warnings[] = 'Jurusan tidak dikenal: ' . implode(', ', $unknown);
                }
            }

            $alamat = $this->cellString($raw, $colMap['alamat'] ?? null);
            $namaPic = $this->cellString($raw, $colMap['nama_pic'] ?? null);
            $jabatanPic = $this->cellString($raw, $colMap['jabatan_pic'] ?? null);
            $kontakPic = $this->cellString($raw, $colMap['kontak_pic'] ?? null);

            $tahunPertamaRaw = $raw[$colMap['tahun_pertama_mou'] ?? -1] ?? null;
            $tahunPertama = $this->parseYear($tahunPertamaRaw);
            if ($tahunPertamaRaw !== null && trim((string) $tahunPertamaRaw) !== '' && $tahunPertama === null) {
                $warnings[] = 'Tahun pertama MoU tidak valid';
            }

            $tanggalMouRaw = $raw[$colMap['tanggal_mou'] ?? -1] ?? null;
            $tanggalMou = $this->parseDate($tanggalMouRaw);
            if ($tanggalMouRaw !== null && trim((string) $tanggalMouRaw) !== '' && $tanggalMou === null) {
                $warnings[] = 'Tanggal MoU tidak valid';
            }

            $tahunHabisRaw = $raw[$colMap['tahun_habis_mou'] ?? -1] ?? null;
            $tahunHabis = $this->parseYear($tahunHabisRaw);
            if ($tahunHabisRaw !== null && trim((string) $tahunHabisRaw) !== '' && $tahunHabis === null) {
                $warnings[] = 'Tahun habis MoU tidak valid';
            }

            if ($tahunPertama !== null && $tahunHabis !== null && $tahunHabis < $tahunPertama) {
                $warnings[] = 'Tahun habis MoU < tahun pertama MoU';
            }

            $existing = $existingByName->get(mb_strtolower($nama));
            $action = $existing ? 'update' : 'create';
            if ($action === 'create') {
                $newCount++;
            } else {
                $updateCount++;
            }
            if (! empty($warnings)) {
                $warningCount++;
            }

            $rows[] = [
                'row_number' => $i + 1,
                'action' => $action,
                'existing_id' => $existing?->id,
                'nama' => $nama,
                'ruang_lingkup' => $ruangLingkup,
                'ruang_lingkup_has_value' => $ruangLingkupRaw !== '',
                'jurusan_ids' => $jurusanIds,
                'jurusan_kodes' => $jurusanKodes,
                'jurusan_has_value' => $jurusanRaw !== '',
                'alamat' => $alamat,
                'kontak_nama' => $namaPic,
                'pic_jabatan' => $jabatanPic,
                'kontak_telepon' => $kontakPic,
                'tahun_pertama_mou' => $tahunPertama,
                'tanggal_mou' => $tanggalMou,
                'tahun_habis_mou' => $tahunHabis,
                'warnings' => $warnings,
            ];
        }

        return [
            'rows' => $rows,
            'summary' => [
                'total' => count($rows),
                'new' => $newCount,
                'update' => $updateCount,
                'warnings' => $warningCount,
            ],
            'errors' => [],
        ];
    }

    public function commitImport(array $previewRows): array
    {
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($previewRows, &$created, &$updated) {
            foreach ($previewRows as $row) {
                $nama = trim((string) ($row['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }

                $existing = PklDudi::whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->first();

                if ($existing) {
                    $updates = [];
                    if (! empty($row['ruang_lingkup_has_value']) && ! empty($row['ruang_lingkup'])) {
                        $updates['ruang_lingkup'] = $row['ruang_lingkup'];
                    }
                    if (($row['alamat'] ?? '') !== '') {
                        $updates['alamat'] = $row['alamat'];
                    }
                    if (($row['kontak_nama'] ?? '') !== '') {
                        $updates['kontak_nama'] = $row['kontak_nama'];
                    }
                    if (($row['pic_jabatan'] ?? '') !== '') {
                        $updates['pic_jabatan'] = $row['pic_jabatan'];
                    }
                    if (($row['kontak_telepon'] ?? '') !== '') {
                        $updates['kontak_telepon'] = $row['kontak_telepon'];
                    }
                    if (! empty($row['tahun_pertama_mou'])) {
                        $updates['tahun_pertama_mou'] = (int) $row['tahun_pertama_mou'];
                    }
                    if (! empty($row['tanggal_mou'])) {
                        $updates['tanggal_mou'] = $row['tanggal_mou'];
                    }
                    if (! empty($row['tahun_habis_mou'])) {
                        $updates['tahun_habis_mou'] = (int) $row['tahun_habis_mou'];
                    }

                    if (! empty($updates)) {
                        $existing->update($updates);
                    }

                    if (! empty($row['jurusan_has_value']) && ! empty($row['jurusan_ids'])) {
                        $existing->jurusans()->sync(array_map('intval', $row['jurusan_ids']));
                    }

                    $updated++;
                } else {
                    $dudi = PklDudi::create([
                        'nama' => $nama,
                        'ruang_lingkup' => ! empty($row['ruang_lingkup']) ? $row['ruang_lingkup'] : null,
                        'alamat' => ($row['alamat'] ?? '') !== '' ? $row['alamat'] : null,
                        'kontak_nama' => ($row['kontak_nama'] ?? '') !== '' ? $row['kontak_nama'] : null,
                        'pic_jabatan' => ($row['pic_jabatan'] ?? '') !== '' ? $row['pic_jabatan'] : null,
                        'kontak_telepon' => ($row['kontak_telepon'] ?? '') !== '' ? $row['kontak_telepon'] : null,
                        'tahun_pertama_mou' => ! empty($row['tahun_pertama_mou']) ? (int) $row['tahun_pertama_mou'] : null,
                        'tanggal_mou' => ! empty($row['tanggal_mou']) ? $row['tanggal_mou'] : null,
                        'tahun_habis_mou' => ! empty($row['tahun_habis_mou']) ? (int) $row['tahun_habis_mou'] : null,
                        'is_active' => true,
                    ]);

                    if (! empty($row['jurusan_ids'])) {
                        $dudi->jurusans()->sync(array_map('intval', $row['jurusan_ids']));
                    }

                    $created++;
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
        ];
    }

    protected function resolveHeaderMap(array $headerRow): array
    {
        $aliases = [
            'nama' => ['nama perusahaan', 'nama dudi', 'nama mitra', 'perusahaan', 'mitra du/di', 'mitra dudi'],
            'ruang_lingkup' => ['ruang lingkup', 'ruang lingkup kerjasama', 'ruang lingkup kerja sama'],
            'kompetensi_keahlian' => ['kompetensi keahlian', 'jurusan', 'konsentrasi keahlian', 'program keahlian'],
            'alamat' => ['alamat perusahaan', 'alamat', 'alamat dudi', 'alamat lengkap'],
            'nama_pic' => ['nama pic', 'pic', 'kontak nama', 'nama kontak'],
            'jabatan_pic' => ['jabatan pic', 'jabatan', 'pic jabatan'],
            'kontak_pic' => ['kontak pic', 'no hp pic', 'telepon pic', 'no telepon', 'kontak telepon', 'hp pic'],
            'tahun_pertama_mou' => ['tahun pertama kali mou', 'tahun pertama mou', 'tahun awal mou', 'tahun mou pertama'],
            'tanggal_mou' => ['tanggal mou', 'tgl mou'],
            'tahun_habis_mou' => ['tahun habis mou', 'tahun berakhir mou', 'habis mou', 'berakhir mou'],
        ];

        $map = [];
        foreach ($headerRow as $colIdx => $cellVal) {
            $norm = trim((string) preg_replace('/\s+/', ' ', mb_strtolower((string) $cellVal)));
            if ($norm === '') {
                continue;
            }

            foreach ($aliases as $key => $candidates) {
                if (isset($map[$key])) {
                    continue;
                }
                foreach ($candidates as $cand) {
                    if ($norm === $cand || str_starts_with($norm, $cand)) {
                        $map[$key] = (int) $colIdx;
                        break 2;
                    }
                }
            }
        }

        return $map;
    }

    protected function cellString(array $row, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return '';
        }

        $val = $row[$index];
        if ($val === null) {
            return '';
        }

        return trim((string) $val);
    }

    protected function parseYear(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        if (is_numeric($str)) {
            $year = (int) round((float) $str);
            if ($year >= 1990 && $year <= 2100) {
                return $year;
            }
        }

        if (preg_match('/\b(19\d{2}|20\d{2}|2100)\b/', $str, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    protected function parseDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            try {
                $dt = ExcelDate::excelToDateTimeObject((float) $value);
                return $dt->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $str);
                if ($dt !== false) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
                // Coba format berikutnya
            }
        }

        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function applyColumnWidths($sheet): void
    {
        $widths = [
            'A' => 30,
            'B' => 42,
            'C' => 20,
            'D' => 36,
            'E' => 22,
            'F' => 20,
            'G' => 20,
            'H' => 16,
            'I' => 16,
            'J' => 16,
        ];

        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }
}
