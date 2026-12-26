<?php

namespace App\Modules\Pkl\Support;

use App\Modules\Akademik\Models\Jurusan;

class PklRubricDefinition
{
    /**
     * 4 komponen & 13 aspek penilaian Sidang PKL (skala langsung 0-100; rubrik 4-1 sebagai panduan).
     */
    public const COMPONENTS = [
        'laporan' => [
            'label' => 'Laporan PKL',
            'rata_field' => 'rata_laporan',
            'nilai_field' => 'nilai_laporan',
            'aspects' => [
                'lap_sistematika' => [
                    'label' => 'Sistematika laporan',
                    'levels' => [
                        4 => 'Lengkap, runtut, sesuai pedoman',
                        3 => 'Hampir lengkap, runtut',
                        2 => 'Kurang runtut',
                        1 => 'Tidak sesuai pedoman',
                    ],
                ],
                'lap_isi' => [
                    'label' => 'Isi & kedalaman materi',
                    'levels' => [
                        4 => 'Sangat mendalam, relevan dengan kompetensi',
                        3 => 'Cukup mendalam',
                        2 => 'Kurang mendalam',
                        1 => 'Tidak mencerminkan kegiatan PKL',
                    ],
                ],
                'lap_bahasa' => [
                    'label' => 'Bahasa & penulisan',
                    'levels' => [
                        4 => 'Bahasa baku, ejaan tepat',
                        3 => 'Sedikit kesalahan',
                        2 => 'Banyak kesalahan',
                        1 => 'Sulit dipahami',
                    ],
                ],
                'lap_kerapian' => [
                    'label' => 'Kerapian & kelengkapan',
                    'levels' => [
                        4 => 'Rapi, lengkap (lampiran, jurnal, dll.)',
                        3 => 'Cukup rapi',
                        2 => 'Kurang rapi',
                        1 => 'Tidak rapi & tidak lengkap',
                    ],
                ],
            ],
        ],
        'presentasi' => [
            'label' => 'Presentasi Sidang',
            'rata_field' => 'rata_presentasi',
            'nilai_field' => 'nilai_presentasi',
            'aspects' => [
                'pres_media' => [
                    'label' => 'Media presentasi',
                    'levels' => [
                        4 => 'Menarik & informatif',
                        3 => 'Cukup menarik',
                        2 => 'Kurang menarik',
                        1 => 'Tidak menggunakan media',
                    ],
                ],
                'pres_penguasaan' => [
                    'label' => 'Penguasaan materi',
                    'levels' => [
                        4 => 'Sangat menguasai',
                        3 => 'Menguasai',
                        2 => 'Kurang menguasai',
                        1 => 'Tidak menguasai',
                    ],
                ],
                'pres_waktu' => [
                    'label' => 'Manajemen waktu',
                    'levels' => [
                        4 => 'Sangat tepat',
                        3 => 'Cukup tepat',
                        2 => 'Kurang tepat',
                        1 => 'Tidak sesuai waktu',
                    ],
                ],
            ],
        ],
        'sikap' => [
            'label' => 'Sikap dan Profesionalisme',
            'rata_field' => 'rata_sikap',
            'nilai_field' => 'nilai_sikap',
            'aspects' => [
                'sikap_etika' => [
                    'label' => 'Etika & sopan santun',
                    'levels' => [
                        4 => 'Sangat baik',
                        3 => 'Baik',
                        2 => 'Cukup',
                        1 => 'Kurang',
                    ],
                ],
                'sikap_penampilan' => [
                    'label' => 'Kerapian & penampilan',
                    'levels' => [
                        4 => 'Sangat rapi & sesuai standar',
                        3 => 'Rapi',
                        2 => 'Kurang rapi',
                        1 => 'Tidak rapi',
                    ],
                ],
                'sikap_tanggung_jawab' => [
                    'label' => 'Kejujuran & tanggung jawab',
                    'levels' => [
                        4 => 'Sangat bertanggung jawab',
                        3 => 'Bertanggung jawab',
                        2 => 'Kurang',
                        1 => 'Tidak bertanggung jawab',
                    ],
                ],
            ],
        ],
        'tanya_jawab' => [
            'label' => 'Tanya Jawab',
            'rata_field' => 'rata_tanya_jawab',
            'nilai_field' => 'nilai_tanya_jawab',
            'aspects' => [
                'tj_ketepatan' => [
                    'label' => 'Ketepatan jawaban',
                    'levels' => [
                        4 => 'Sangat tepat & logis',
                        3 => 'Tepat',
                        2 => 'Kurang tepat',
                        1 => 'Tidak tepat',
                    ],
                ],
                'tj_sikap' => [
                    'label' => 'Sikap saat menjawab',
                    'levels' => [
                        4 => 'Tenang & sopan',
                        3 => 'Cukup sopan',
                        2 => 'Kurang percaya diri',
                        1 => 'Tidak sopan',
                    ],
                ],
                'tj_argumentasi' => [
                    'label' => 'Argumentasi',
                    'levels' => [
                        4 => 'Kuat & berdasarkan pengalaman PKL',
                        3 => 'Cukup kuat',
                        2 => 'Lemah',
                        1 => 'Tidak mampu menjelaskan',
                    ],
                ],
            ],
        ],
    ];

    public static function allAspectFields(): array
    {
        $fields = [];
        foreach (self::COMPONENTS as $comp) {
            foreach (array_keys($comp['aspects']) as $field) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * Blueprint 4 TP CP PKL Kemendikdasmen universal untuk seluruh jurusan.
     */
    public static function defaultTpsForJurusan(string $jurusanKode = ''): array
    {
        return [
            [
                'urutan' => 1,
                'kode' => 'TP 1',
                'elemen' => 'soft_skills',
                'deskripsi' => 'Menerapkan soft skills yang dibutuhkan dalam dunia kerja (tempat PKL).',
            ],
            [
                'urutan' => 2,
                'kode' => 'TP 2',
                'elemen' => 'pos_k3lh_hard_skills',
                'deskripsi' => 'Menerapkan norma, POS (Prosedur Operasional Standar), dan K3LH yang ada pada dunia kerja (tempat PKL).',
            ],
            [
                'urutan' => 3,
                'kode' => 'TP 3',
                'elemen' => 'pengembangan_hard_skills',
                'deskripsi' => 'Menerapkan kompetensi teknis (hard skills) yang sudah dipelajari di sekolah dan/atau baru dipelajari pada dunia kerja (tempat PKL).',
            ],
            [
                'urutan' => 4,
                'kode' => 'TP 4',
                'elemen' => 'kewirausahaan',
                'deskripsi' => 'Memahami alur bisnis dunia kerja tempat PKL dan wawasan kemandirian berwirausaha.',
            ],
        ];
    }

    public static function resolveProgramAndKonsentrasi(?Jurusan $jurusan): array
    {
        $kode = strtoupper(trim((string) ($jurusan?->kode ?? '')));

        return match ($kode) {
            'PPLG' => [
                'program' => 'Pengembangan Perangkat Lunak dan Gim',
                'konsentrasi' => 'Rekayasa Perangkat Lunak',
            ],
            'TJKT' => [
                'program' => 'Teknik Jaringan Komputer dan Telekomunikasi',
                'konsentrasi' => 'Teknik Komputer dan Jaringan',
            ],
            'HTL' => [
                'program' => 'Perhotelan',
                'konsentrasi' => 'Perhotelan',
            ],
            'PMN' => [
                'program' => 'Pemasaran',
                'konsentrasi' => 'Pemasaran',
            ],
            default => [
                'program' => $jurusan?->nama ?? '-',
                'konsentrasi' => $jurusan?->nama ?? '-',
            ],
        };
    }
}
