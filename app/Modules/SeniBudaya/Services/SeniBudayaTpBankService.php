<?php

namespace App\Modules\SeniBudaya\Services;

use App\Modules\Akademik\Models\Semester;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use Illuminate\Support\Facades\DB;

class SeniBudayaTpBankService
{
    private const GENERIC_DUMMY_PREFIX = 'Mengekspresikan gagasan dan karya seni budaya dengan memperhatikan estetika dan teknik dasar';

    /**
     * Bank Tujuan Pembelajaran (TP) Standar Kurikulum Merdeka SMK (BSKAP 032/H/KR/2024)
     * per Cabang Seni Budaya (2 TP/semester: Ganjil STS 1 & SAS, Genap STS 2 & SAT)
     */
    public static function bank(): array
    {
        return [
            'TARI' => [
                'aliases' => ['tari', 'seni tari', 'tari tradisional'],
                'ganjil' => [
                    [
                        'kode' => 'TP 1',
                        'target_asesmen' => 'STS 1',
                        'urutan' => 1,
                        'deskripsi' => 'Mengeksplorasi unsur gerak tari (ruang, waktu, dan tenaga) serta menerapkan teknik dasar olah tubuh, wiraga, dan wirama secara terukur.',
                    ],
                    [
                        'kode' => 'TP 2',
                        'target_asesmen' => 'SAS',
                        'urutan' => 2,
                        'deskripsi' => 'Menganalisis ragam gerak, pola lantai, dan nilai estetis tari tradisi Nusantara khususnya tari Sunda/Jawa Barat serta memperagakannya sesuai iringan dan wirasa.',
                    ],
                ],
                'genap' => [
                    [
                        'kode' => 'TP 3',
                        'target_asesmen' => 'STS 2',
                        'urutan' => 1,
                        'deskripsi' => 'Merancang dan mengembangkan komposisi gerak tari kreasi baru berbasis kearifan lokal dengan memadukan pola lantai, properti, dan dinamika ruang secara kolaboratif.',
                    ],
                    [
                        'kode' => 'TP 4',
                        'target_asesmen' => 'SAT',
                        'urutan' => 2,
                        'deskripsi' => 'Menyajikan pergelaran karya tari kreasi secara utuh dengan tata rias, busana, dan iringan yang serasi serta merefleksikan proses dan nilai estetikanya.',
                    ],
                ],
            ],
            'MUSIK' => [
                'aliases' => ['musik', 'seni musik', 'musik modern', 'sb-musik'],
                'ganjil' => [
                    [
                        'kode' => 'TP 1',
                        'target_asesmen' => 'STS 1',
                        'urutan' => 1,
                        'deskripsi' => 'Mengeksplorasi unsur musik (ritme, melodi, harmoni, dinamika, dan tempo) serta menerapkan teknik dasar permainan instrumen atau vokal secara tepat.',
                    ],
                    [
                        'kode' => 'TP 2',
                        'target_asesmen' => 'SAS',
                        'urutan' => 2,
                        'deskripsi' => 'Mengapresiasi karakter musikal lagu daerah Nusantara dan musik tradisi Sunda serta memainkannya secara ansambel dengan kepekaan irama dan ekspresi.',
                    ],
                ],
                'genap' => [
                    [
                        'kode' => 'TP 3',
                        'target_asesmen' => 'STS 2',
                        'urutan' => 1,
                        'deskripsi' => 'Mengaransemen ulang atau menciptakan karya musik kreatif sederhana dengan memadukan instrumen modern dan nuansa musik tradisi secara harmonis.',
                    ],
                    [
                        'kode' => 'TP 4',
                        'target_asesmen' => 'SAT',
                        'urutan' => 2,
                        'deskripsi' => 'Menampilkan sajian musik secara solo maupun ansambel dengan musikalitas, kekompakan, dan penguasaan panggung yang baik serta mengevaluasi kualitas pertunjukannya.',
                    ],
                ],
            ],
            'PADUS' => [
                'aliases' => ['padus', 'paduan suara', 'vokal', 'choir'],
                'ganjil' => [
                    [
                        'kode' => 'TP 1',
                        'target_asesmen' => 'STS 1',
                        'urutan' => 1,
                        'deskripsi' => 'Menerapkan teknik dasar vokal paduan suara meliputi postur tubuh, pernapasan diafragma, artikulasi, frasering, dan ketepatan intonasi (pitch control).',
                    ],
                    [
                        'kode' => 'TP 2',
                        'target_asesmen' => 'SAS',
                        'urutan' => 2,
                        'deskripsi' => 'Menyanyikan repertoar lagu nasional dan lagu daerah Nusantara/Sunda secara unisono maupun pembagian suara (SATB/SSA) dengan keseimbangan warna suara (blending) dan dinamika.',
                    ],
                ],
                'genap' => [
                    [
                        'kode' => 'TP 3',
                        'target_asesmen' => 'STS 2',
                        'urutan' => 1,
                        'deskripsi' => 'Menginterpretasikan partitur paduan suara multisuara dengan merespons aba-aba dirigen (conducting), keselarasan harmoni antarseksi suara, dan ekspresi musikal.',
                    ],
                    [
                        'kode' => 'TP 4',
                        'target_asesmen' => 'SAT',
                        'urutan' => 2,
                        'deskripsi' => 'Menyajikan konser atau penampilan paduan suara secara kolektif dengan disiplin panggung, kekompakan harmoni, serta merefleksikan capaian artistik kelompok.',
                    ],
                ],
            ],
            'RUPA' => [
                'aliases' => ['rupa', 'seni rupa'],
                'ganjil' => [
                    [
                        'kode' => 'TP 1',
                        'target_asesmen' => 'STS 1',
                        'urutan' => 1,
                        'deskripsi' => 'Mengeksplorasi unsur dan prinsip seni rupa (garis, bentuk, warna, tekstur, proporsi, dan komposisi) melalui teknik dasar menggambar bentuk, sketsa, dan arsiran.',
                    ],
                    [
                        'kode' => 'TP 2',
                        'target_asesmen' => 'SAS',
                        'urutan' => 2,
                        'deskripsi' => 'Mengapresiasi ragam hias dan kriya Nusantara khususnya motif budaya Sunda/Garut serta mengaplikasikannya ke dalam karya seni rupa dua dimensi secara estetis.',
                    ],
                ],
                'genap' => [
                    [
                        'kode' => 'TP 3',
                        'target_asesmen' => 'STS 2',
                        'urutan' => 1,
                        'deskripsi' => 'Merancang dan menciptakan karya seni rupa dua atau tiga dimensi (lukis, ilustrasi, desain, atau kriya terapan) menggunakan media, alat, dan teknik pilihan secara orisinal.',
                    ],
                    [
                        'kode' => 'TP 4',
                        'target_asesmen' => 'SAT',
                        'urutan' => 2,
                        'deskripsi' => 'Mengkurasi, memamerkan, dan mempresentasikan portofolio karya seni rupa secara tertata serta memberikan apresiasi dan kritik seni yang konstruktif.',
                    ],
                ],
            ],
            'TEATER' => [
                'aliases' => ['teater', 'seni teater', 'drama'],
                'ganjil' => [
                    [
                        'kode' => 'TP 1',
                        'target_asesmen' => 'STS 1',
                        'urutan' => 1,
                        'deskripsi' => 'Menerapkan teknik dasar keaktoran meliputi olah tubuh, olah vokal, olah rasa, konsentrasi, dan improvisasi untuk membangun kepekaan peran di atas panggung.',
                    ],
                    [
                        'kode' => 'TP 2',
                        'target_asesmen' => 'SAS',
                        'urutan' => 2,
                        'deskripsi' => 'Menganalisis struktur lakon, penokohan, dan konflik dalam naskah drama bertema kearifan lokal Nusantara/Sunda serta mempraktikkan pembacaan naskah (reading) dan blocking dasar.',
                    ],
                ],
                'genap' => [
                    [
                        'kode' => 'TP 3',
                        'target_asesmen' => 'STS 2',
                        'urutan' => 1,
                        'deskripsi' => 'Menyusun adaptasi naskah pendek dan merancang unsur artistik pementasan (tata panggung, kostum, rias, bunyi, dan cahaya) secara kolaboratif dalam tim produksi teater.',
                    ],
                    [
                        'kode' => 'TP 4',
                        'target_asesmen' => 'SAT',
                        'urutan' => 2,
                        'deskripsi' => 'Mementaskan lakon teater secara utuh dengan penghayatan karakter, artikulasi, dan interaksi panggung yang komunikatif serta merefleksikan pesan moral dan estetika pertunjukan.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Resolusi daftar TP standar untuk cabang & tipe semester ('ganjil'|'genap')
     */
    public function resolveTpsForCabang(SeniBudaya $cabang, string $semesterType): array
    {
        $bank = self::bank();
        $semKey = str_contains(strtolower($semesterType), 'genap') ? 'genap' : 'ganjil';

        $kodeNorm = strtolower(trim((string) $cabang->kode));
        $namaNorm = strtolower(trim((string) $cabang->nama));

        foreach ($bank as $canonCode => $entry) {
            if ($kodeNorm === strtolower($canonCode)) {
                return $entry[$semKey] ?? [];
            }

            foreach ($entry['aliases'] as $alias) {
                if ($kodeNorm === $alias || $namaNorm === $alias) {
                    return $entry[$semKey] ?? [];
                }
            }
        }

        // Fallback partial match pada nama cabang
        foreach ($bank as $entry) {
            foreach ($entry['aliases'] as $alias) {
                if ($alias !== '' && str_contains($namaNorm, $alias)) {
                    return $entry[$semKey] ?? [];
                }
            }
        }

        return [];
    }

    /**
     * Sinkronkan TP standar untuk satu semester (opsional difilter per cabang)
     */
    public function syncForSemester(
        Semester $semester,
        ?int $cabangId = null,
        bool $cleanGenericDummy = false,
        bool $dryRun = false
    ): array {
        $semType = str_contains(strtolower($semester->semester), 'genap') ? 'genap' : 'ganjil';

        $cabangQuery = SeniBudaya::where('is_active', true)->orderBy('nama');
        if ($cabangId !== null) {
            $cabangQuery->where('id', $cabangId);
        }
        $cabangs = $cabangQuery->get();

        $runWork = function () use ($cabangs, $semester, $semType, $cleanGenericDummy, $dryRun): array {
            $created = 0;
            $updated = 0;
            $unchanged = 0;
            $cleanedDummy = 0;
            $skippedCabangs = [];
            $items = [];

            foreach ($cabangs as $cabang) {
                $tpDefs = $this->resolveTpsForCabang($cabang, $semType);
                if (empty($tpDefs)) {
                    $skippedCabangs[] = $cabang->nama;
                    continue;
                }

                if ($cleanGenericDummy) {
                    $dummyQuery = SeniBudayaTp::where('seni_budaya_id', $cabang->id)
                        ->where('semester_id', $semester->id)
                        ->where(function ($q) {
                            $q->where('target_asesmen', 'sts')
                                ->orWhere('deskripsi', 'like', self::GENERIC_DUMMY_PREFIX . '%');
                        });

                    if ($dryRun) {
                        $cleanedDummy += $dummyQuery->count();
                    } else {
                        $cleanedDummy += $dummyQuery->delete();
                    }
                }

                foreach ($tpDefs as $def) {
                    $existing = SeniBudayaTp::where('seni_budaya_id', $cabang->id)
                        ->where('semester_id', $semester->id)
                        ->where('kode', $def['kode'])
                        ->first();

                    if ($existing) {
                        $needsUpdate = $existing->deskripsi !== $def['deskripsi']
                            || $existing->target_asesmen !== $def['target_asesmen']
                            || (int) $existing->urutan !== (int) $def['urutan']
                            || !$existing->is_active;

                        if ($needsUpdate) {
                            if (!$dryRun) {
                                $existing->update([
                                    'deskripsi' => $def['deskripsi'],
                                    'target_asesmen' => $def['target_asesmen'],
                                    'urutan' => $def['urutan'],
                                    'is_active' => true,
                                ]);
                            }
                            $updated++;
                            $status = 'updated';
                        } else {
                            $unchanged++;
                            $status = 'unchanged';
                        }
                    } else {
                        if (!$dryRun) {
                            SeniBudayaTp::create([
                                'seni_budaya_id' => $cabang->id,
                                'semester_id' => $semester->id,
                                'kode' => $def['kode'],
                                'deskripsi' => $def['deskripsi'],
                                'target_asesmen' => $def['target_asesmen'],
                                'urutan' => $def['urutan'],
                                'is_active' => true,
                            ]);
                        }
                        $created++;
                        $status = 'created';
                    }

                    $items[] = [
                        'cabang' => $cabang->nama,
                        'semester' => ucfirst($semester->semester),
                        'kode' => $def['kode'],
                        'target_asesmen' => $def['target_asesmen'],
                        'status' => $status,
                    ];
                }
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'cleaned_dummy' => $cleanedDummy,
                'skipped_cabangs' => $skippedCabangs,
                'items' => $items,
            ];
        };

        return $dryRun ? $runWork() : DB::transaction($runWork);
    }

    /**
     * Sinkronkan TP standar untuk seluruh semester (Ganjil & Genap) dalam suatu Tahun Ajaran
     */
    public function syncForTahunAjaran(
        int $tahunAjaranId,
        ?int $cabangId = null,
        bool $cleanGenericDummy = false,
        bool $dryRun = false
    ): array {
        $semesters = Semester::where('tahun_ajaran_id', $tahunAjaranId)
            ->orderBy('id')
            ->get();

        $totals = [
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'cleaned_dummy' => 0,
            'skipped_cabangs' => [],
            'items' => [],
        ];

        $execute = function () use ($semesters, $cabangId, $cleanGenericDummy, $dryRun, &$totals): array {
            foreach ($semesters as $semester) {
                $res = $this->syncForSemester($semester, $cabangId, $cleanGenericDummy, $dryRun);
                $totals['created'] += $res['created'];
                $totals['updated'] += $res['updated'];
                $totals['unchanged'] += $res['unchanged'];
                $totals['cleaned_dummy'] += $res['cleaned_dummy'];
                $totals['skipped_cabangs'] = array_values(array_unique(array_merge($totals['skipped_cabangs'], $res['skipped_cabangs'])));
                $totals['items'] = array_merge($totals['items'], $res['items']);
            }

            return $totals;
        };

        return $dryRun ? $execute() : DB::transaction($execute);
    }
}
