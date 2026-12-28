<?php

namespace App\Modules\Pkl\Services;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Pkl\Models\NilaiPklSidang;
use App\Modules\Pkl\Models\NilaiPklTp;
use App\Modules\Pkl\Models\PklDudi;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Pkl\Models\PklTp;
use App\Modules\Pkl\Support\PklRubricDefinition;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PklExcelService
{
    public function __construct(
        protected PklScoreService $scoreService
    ) {
    }

    /**
     * Header kolom Sheet 1 ("Data PKL") — digunakan bersama untuk export & import.
     */
    public static function templateColumns(): array
    {
        $cols = [
            'NIS',
            'NISN',
            'Nama Siswa',
            'Rombel',
            'Jurusan',
            'Nama Mitra DU/DI',
            'Kota/Lokasi DU/DI',
            'Alamat DU/DI',
            'Tanggal Mulai (YYYY-MM-DD)',
            'Tanggal Selesai (YYYY-MM-DD)',
            'Nama Instruktur DUDI',
            'Nama Guru Pembimbing',
            'TP 1 (0-100)',
            'TP 2 (0-100)',
            'TP 3 (0-100)',
            'TP 4 (0-100)',
            'Sakit',
            'Izin',
            'Alpa',
            'Catatan Instruktur',
        ];

        foreach (PklRubricDefinition::COMPONENTS as $comp) {
            foreach ($comp['aspects'] as $asp) {
                $cols[] = $comp['label'] . ': ' . $asp['label'] . ' (0-100)';
            }
        }

        return $cols;
    }

    public function buildTemplateSpreadsheet(Semester $semester, ?int $rombelId = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data PKL');

        $headers = self::templateColumns();
        foreach ($headers as $idx => $label) {
            $cell = Coordinate::stringFromColumnIndex($idx + 1) . '1';
            $sheet->setCellValue($cell, $label);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastCol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE2E8F0');

        $query = Siswa::with(['rombel.jurusan'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));

        if ($rombelId) {
            $query->inRombel($rombelId);
        } else {
            $query->whereHas('rombel', fn ($q) => $q->where('tingkat', 'XII'));
        }

        $siswas = $query->orderBy('nama')->get();
        $placementsBySiswa = PklPenempatan::with(['dudi', 'pembimbing', 'nilaiTps.tp', 'nilaiSidang'])
            ->where('semester_id', $semester->id)
            ->whereIn('siswa_id', $siswas->pluck('id'))
            ->get()
            ->groupBy('siswa_id');

        $rowNum = 2;
        foreach ($siswas as $siswa) {
            $p = $placementsBySiswa->get($siswa->id)?->first();
            $tpScores = [];
            if ($p) {
                foreach ($p->nilaiTps as $nt) {
                    if ($nt->tp) {
                        $tpScores[$nt->tp->urutan] = $nt->skor !== null ? (float) $nt->skor : '';
                    }
                }
            }
            $sidang = $p?->nilaiSidang;

            $values = [
                $siswa->nipd ?? '',
                $siswa->nisn ?? '',
                $siswa->nama ?? '',
                $siswa->rombel?->nama ?? '',
                $siswa->rombel?->jurusan?->kode ?? '',
                $p?->dudi?->nama ?? '',
                $p?->dudi?->kota ?? '',
                $p?->dudi?->alamat ?? '',
                $p?->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : '',
                $p?->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : '',
                $p?->instruktur_nama ?? '',
                $p ? ($p->nama_pembimbing !== '-' ? $p->nama_pembimbing : '') : '',
                $tpScores[1] ?? '',
                $tpScores[2] ?? '',
                $tpScores[3] ?? '',
                $tpScores[4] ?? '',
                $p ? $p->sakit : 0,
                $p ? $p->izin : 0,
                $p ? $p->alpa : 0,
                $p?->catatan_instruktur ?? '',
            ];

            foreach (PklRubricDefinition::allAspectFields() as $field) {
                $values[] = $sidang?->{$field} ?? '';
            }

            foreach ($values as $colIdx => $val) {
                $cell = Coordinate::stringFromColumnIndex($colIdx + 1) . $rowNum;
                $sheet->setCellValue($cell, $val);
            }
            $rowNum++;
        }

        for ($i = 1; $i <= count($headers); $i++) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        // Sheet 2: Referensi TP & Rubrik
        $ref = $spreadsheet->createSheet();
        $ref->setTitle('Referensi TP & Rubrik');
        $ref->setCellValue('A1', 'Referensi Tujuan Pembelajaran (TP) PKL');
        $ref->getStyle('A1')->getFont()->setBold(true);
        $ref->fromArray([['Jurusan', 'Kode', 'Elemen', 'Deskripsi TP']], null, 'A2');
        $ref->getStyle('A2:D2')->getFont()->setBold(true);

        $tps = PklTp::with('jurusan')
            ->where('semester_id', $semester->id)
            ->orderBy('jurusan_id')
            ->orderBy('urutan')
            ->get();

        $r = 3;
        foreach ($tps as $tp) {
            $ref->fromArray([[
                $tp->jurusan?->kode ?? '-',
                $tp->kode,
                $tp->elemen_label,
                $tp->deskripsi,
            ]], null, "A{$r}");
            $r++;
        }

        $r += 2;
        $ref->setCellValue("A{$r}", 'Referensi Rubrik Panduan Sidang PKL (Nilai Input Skala 0-100)');
        $ref->getStyle("A{$r}")->getFont()->setBold(true);
        $r++;
        $ref->fromArray([['Komponen', 'Aspek', '4 (Sangat Baik)', '3 (Baik)', '2 (Cukup)', '1 (Kurang)']], null, "A{$r}");
        $ref->getStyle("A{$r}:F{$r}")->getFont()->setBold(true);
        $r++;

        foreach (PklRubricDefinition::COMPONENTS as $comp) {
            foreach ($comp['aspects'] as $asp) {
                $ref->fromArray([[
                    $comp['label'],
                    $asp['label'],
                    $asp['levels'][4],
                    $asp['levels'][3],
                    $asp['levels'][2],
                    $asp['levels'][1],
                ]], null, "A{$r}");
                $r++;
            }
        }

        foreach (range('A', 'F') as $col) {
            $ref->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function previewImport(string $filePath, Semester $semester): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $rows = $spreadsheet->getSheet(0)->toArray(null, true, true, false);

        if (count($rows) < 2) {
            return ['rows' => [], 'valid_count' => 0, 'error_count' => 0];
        }

        $aspectFields = PklRubricDefinition::allAspectFields();
        $siswasByNisn = Siswa::with('rombel.jurusan')->whereNotNull('nisn')->get()->keyBy(fn ($s) => trim((string) $s->nisn));
        $siswasByNipd = Siswa::with('rombel.jurusan')->whereNotNull('nipd')->get()->keyBy(fn ($s) => trim((string) $s->nipd));
        $siswasByName = Siswa::with('rombel.jurusan')->get()->keyBy(fn ($s) => mb_strtolower(trim((string) $s->nama)));

        $preview = [];
        $validCount = 0;
        $errorCount = 0;

        for ($i = 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            $nis = trim((string) ($r[0] ?? ''));
            $nisn = trim((string) ($r[1] ?? ''));
            $nama = trim((string) ($r[2] ?? ''));
            $dudiNama = trim((string) ($r[5] ?? ''));

            if ($nis === '' && $nisn === '' && $nama === '' && $dudiNama === '') {
                continue;
            }

            $errors = [];
            $siswa = ($nisn !== '' ? $siswasByNisn->get($nisn) : null)
                ?? ($nis !== '' ? $siswasByNipd->get($nis) : null)
                ?? ($nama !== '' ? $siswasByName->get(mb_strtolower($nama)) : null);

            if (! $siswa) {
                $errors[] = 'Siswa tidak ditemukan';
            }
            if ($dudiNama === '') {
                $errors[] = 'Nama Mitra DU/DI kosong';
            }

            $tglMulai = $this->parseDateCell($r[8] ?? null);
            $tglSelesai = $this->parseDateCell($r[9] ?? null);
            if (($r[8] ?? '') !== '' && $r[8] !== null && $tglMulai === null) {
                $errors[] = 'Format tanggal mulai invalid';
            }
            if (($r[9] ?? '') !== '' && $r[9] !== null && $tglSelesai === null) {
                $errors[] = 'Format tanggal selesai invalid';
            }

            $tpScores = [];
            for ($t = 1; $t <= 4; $t++) {
                $raw = $r[11 + $t] ?? null;
                if ($raw === null || trim((string) $raw) === '') {
                    $tpScores[$t] = null;
                    continue;
                }
                if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                    $errors[] = "Skor TP {$t} harus 0-100";
                    $tpScores[$t] = null;
                } else {
                    $tpScores[$t] = round((float) $raw, 2);
                }
            }

            $sidangScores = [];
            foreach ($aspectFields as $aIdx => $field) {
                $raw = $r[20 + $aIdx] ?? null;
                $trimmed = $raw === null ? '' : trim((string) $raw);
                if ($trimmed === '' || str_contains($trimmed, '#DIV/0!')) {
                    $sidangScores[$field] = null;
                    continue;
                }
                $normalized = str_replace(',', '.', $trimmed);
                if (! is_numeric($normalized) || (float) $normalized < 0 || (float) $normalized > 100) {
                    $errors[] = "Sidang {$field} harus 0-100";
                    $sidangScores[$field] = null;
                } else {
                    $sidangScores[$field] = round((float) $normalized, 2);
                }
            }

            $isValid = empty($errors);
            $isValid ? $validCount++ : $errorCount++;

            $preview[] = [
                'row_num' => $i + 1,
                'siswa_id' => $siswa?->id,
                'siswa_nama' => $siswa?->nama ?? $nama,
                'jurusan_id' => $siswa?->rombel?->jurusan_id,
                'rombel_nama' => $siswa?->rombel?->nama ?? (string) ($r[3] ?? '-'),
                'dudi_nama' => $dudiNama,
                'dudi_kota' => trim((string) ($r[6] ?? '')),
                'dudi_alamat' => trim((string) ($r[7] ?? '')),
                'tanggal_mulai' => $tglMulai,
                'tanggal_selesai' => $tglSelesai,
                'instruktur_nama' => trim((string) ($r[10] ?? '')),
                'pembimbing_nama' => trim((string) ($r[11] ?? '')),
                'tp_scores' => $tpScores,
                'sakit' => max(0, (int) ($r[16] ?? 0)),
                'izin' => max(0, (int) ($r[17] ?? 0)),
                'alpa' => max(0, (int) ($r[18] ?? 0)),
                'catatan_instruktur' => trim((string) ($r[19] ?? '')),
                'sidang_scores' => $sidangScores,
                'valid' => $isValid,
                'errors' => $errors,
            ];
        }

        return [
            'rows' => $preview,
            'valid_count' => $validCount,
            'error_count' => $errorCount,
        ];
    }

    public function commitImport(array $previewRows, Semester $semester): array
    {
        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($previewRows, $semester, &$imported, &$skipped) {
            $periode = $this->scoreService->ensureDefaultPeriode($semester);
            $this->scoreService->seedDefaultTps($semester);

            $tpsByJurusanUrutan = PklTp::where('semester_id', $semester->id)
                ->get()
                ->groupBy('jurusan_id')
                ->map(fn ($group) => $group->keyBy('urutan'));

            $pegawais = Pegawai::all();

            foreach ($previewRows as $row) {
                if (empty($row['valid']) || empty($row['siswa_id']) || empty($row['dudi_nama'])) {
                    $skipped++;
                    continue;
                }

                $dudi = PklDudi::whereRaw('LOWER(nama) = ?', [mb_strtolower(trim($row['dudi_nama']))])->first();
                if (! $dudi) {
                    $dudi = PklDudi::create([
                        'nama' => $row['dudi_nama'],
                        'kota' => $row['dudi_kota'] ?: null,
                        'alamat' => $row['dudi_alamat'] ?: null,
                        'is_active' => true,
                    ]);
                }

                $pembimbingPegawai = null;
                $pembimbingNama = trim((string) ($row['pembimbing_nama'] ?? ''));
                if ($pembimbingNama !== '') {
                    $needle = mb_strtolower($pembimbingNama);
                    $pembimbingPegawai = $pegawais->first(function (Pegawai $p) use ($needle) {
                        return str_contains(mb_strtolower((string) $p->nama_lengkap), $needle)
                            || mb_strtolower($p->nama_gelar) === $needle;
                    });
                }

                $penempatan = PklPenempatan::updateOrCreate(
                    [
                        'siswa_id' => $row['siswa_id'],
                        'semester_id' => $semester->id,
                        'pkl_dudi_id' => $dudi->id,
                    ],
                    [
                        'pkl_periode_id' => $periode->id,
                        'pembimbing_pegawai_id' => $pembimbingPegawai?->id,
                        'pembimbing_nama_manual' => $pembimbingPegawai ? null : ($pembimbingNama ?: null),
                        'instruktur_nama' => $row['instruktur_nama'] ?: null,
                        'tanggal_mulai' => $row['tanggal_mulai'] ?: $periode->tanggal_mulai_default,
                        'tanggal_selesai' => $row['tanggal_selesai'] ?: $periode->tanggal_selesai_default,
                        'sakit' => (int) ($row['sakit'] ?? 0),
                        'izin' => (int) ($row['izin'] ?? 0),
                        'alpa' => (int) ($row['alpa'] ?? 0),
                        'catatan_instruktur' => $row['catatan_instruktur'] ?: null,
                        'status' => 'aktif',
                    ]
                );

                $jurusanTps = $tpsByJurusanUrutan->get($row['jurusan_id']);
                if ($jurusanTps) {
                    foreach (($row['tp_scores'] ?? []) as $urutan => $skor) {
                        $tp = $jurusanTps->get((int) $urutan);
                        if (! $tp || $skor === null) {
                            continue;
                        }
                        NilaiPklTp::updateOrCreate(
                            [
                                'pkl_penempatan_id' => $penempatan->id,
                                'pkl_tp_id' => $tp->id,
                            ],
                            [
                                'skor' => $skor,
                            ]
                        );
                    }
                }

                $sidangScores = array_filter($row['sidang_scores'] ?? [], fn ($v) => $v !== null);
                if (! empty($sidangScores)) {
                    $calc = $this->scoreService->calculateSidang($row['sidang_scores']);
                    NilaiPklSidang::updateOrCreate(
                        ['pkl_penempatan_id' => $penempatan->id],
                        array_merge($sidangScores, $calc)
                    );
                }

                $this->scoreService->recalculatePenempatan($penempatan);
                $imported++;
            }
        });

        return [
            'imported' => $imported,
            'skipped' => $skipped,
        ];
    }

    public function getFilteredPlacements(int $semesterId, ?int $jurusanId = null, string $search = ''): Collection
    {
        if (! $semesterId) {
            return collect();
        }

        $query = PklPenempatan::with(['dudi', 'siswa.rombel.jurusan', 'pembimbing', 'nilaiAkhir'])
            ->where('semester_id', $semesterId);

        if ($jurusanId) {
            $query->whereHas('siswa.rombel', fn ($q) => $q->where('jurusan_id', $jurusanId));
        }

        $term = trim($search);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->whereHas('siswa', fn ($s) => $s->where('nama', 'like', $like)->orWhere('nisn', 'like', $like)->orWhere('nipd', 'like', $like))
                    ->orWhereHas('dudi', fn ($d) => $d->where('nama', 'like', $like)->orWhere('kota', 'like', $like)->orWhere('alamat', 'like', $like))
                    ->orWhere('instruktur_nama', 'like', $like)
                    ->orWhere('pembimbing_nama_manual', 'like', $like)
                    ->orWhereHas('pembimbing', fn ($p) => $p->where('nama_lengkap', 'like', $like));
            });
        }

        return $query->get()
            ->sortBy(fn ($p) => sprintf(
                '%s|%s',
                strtolower((string) ($p->dudi?->nama ?? 'zzz')),
                strtolower((string) ($p->siswa?->nama ?? ''))
            ))
            ->values();
    }

    public static function csvColumns(): array
    {
        return [
            'No',
            'Mitra DU/DI',
            'Kota/Lokasi',
            'Alamat DU/DI',
            'NIS',
            'NISN',
            'Nama Siswa',
            'Rombel',
            'Jurusan',
            'Tanggal Mulai',
            'Tanggal Selesai',
            'Durasi',
            'Instruktur DUDI',
            'Jabatan Instruktur',
            'Guru Pembimbing',
            'Status',
        ];
    }

    /**
     * @param resource $handle
     */
    public function writePlacementsCsv($handle, Semester $semester, ?int $jurusanId = null, string $search = ''): void
    {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::csvColumns(), ',', '"', '');

        $rows = $this->getFilteredPlacements($semester->id, $jurusanId, $search);
        foreach ($rows as $idx => $p) {
            fputcsv($handle, [
                $idx + 1,
                $p->dudi?->nama ?? '-',
                $p->lokasi_dudi,
                $p->dudi?->alamat ?? '',
                $p->siswa?->nipd ?? '',
                $p->siswa?->nisn ?? '',
                $p->siswa?->nama ?? '',
                $p->siswa?->rombel?->nama ?? '',
                $p->siswa?->rombel?->jurusan?->kode ?? '',
                $p->tanggal_mulai?->format('Y-m-d') ?? '',
                $p->tanggal_selesai?->format('Y-m-d') ?? '',
                $p->durasi_label,
                $p->instruktur_nama ?? '',
                $p->instruktur_jabatan ?? '',
                $p->nama_pembimbing,
                $p->status ?? 'aktif',
            ], ',', '"', '');
        }
    }

    private function parseDateCell(mixed $val): ?string
    {
        if ($val === null || trim((string) $val) === '') {
            return null;
        }
        try {
            if (is_numeric($val)) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val)->format('Y-m-d');
            }
            return Carbon::parse((string) $val)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
