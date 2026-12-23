<?php

namespace App\Console\Commands;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Mapel;
use App\Modules\Akademik\Models\MapelPilihan;
use App\Modules\Akademik\Models\Semester;
use App\Modules\Akademik\Models\StrukturKurikulum;
use App\Modules\Akademik\Models\TahunAjaran;
use App\Modules\Ekstrakurikuler\Models\Ekstrakurikuler;
use App\Modules\Ekstrakurikuler\Models\EkstrakurikulerAnggota;
use App\Modules\Kepegawaian\Models\PenugasanMengajar;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\MapelPilihanTp;
use App\Modules\Penilaian\Models\NilaiAkhir;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Penilaian\Models\PengaturanPenilaian;
use App\Modules\Penilaian\Models\TujuanPembelajaran;
use App\Modules\SeniBudaya\Models\SeniBudaya;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\SeniBudaya\Models\SeniBudayaTp;
use App\Modules\Sistem\Models\PeriodeRapor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AlignRaporSemesterMasterCommand extends Command
{
    protected $signature = 'siwaraga:align-rapor-sem1-master {--commit : Terapkan perubahan ke database (default: dry-run)}';

    protected $description = 'Penyelarasan data master, struktur kurikulum, bobot 40/30/30, TP Seni Budaya & KKA, serta pembersihan anomali siswa untuk Rapor Pemerintah Sem 1 TA 2026/2027.';

    public function handle(): int
    {
        $commit = (bool) $this->option('commit');
        $modeLabel = $commit ? 'COMMIT (PERUBAHAN DISIMPAN)' : 'DRY-RUN (SIMULASI, TANPA PERUBAHAN DB)';
        $this->info("=== Penyelarasan Master Rapor Semester 1 [{$modeLabel}] ===");

        $ta = TahunAjaran::where('nama', '2026/2027')->first()
            ?? TahunAjaran::where('is_active', true)->first();

        if (! $ta) {
            $this->error('Tahun Ajaran 2026/2027 atau Tahun Ajaran aktif tidak ditemukan.');
            return self::FAILURE;
        }

        $sem1 = Semester::where('tahun_ajaran_id', $ta->id)->where('semester', 'ganjil')->first();
        $sem2 = Semester::where('tahun_ajaran_id', $ta->id)->where('semester', 'genap')->first();

        if (! $sem1) {
            $this->error("Semester Ganjil untuk TA {$ta->nama} tidak ditemukan.");
            return self::FAILURE;
        }

        $report = [];

        $run = function () use ($commit, $ta, $sem1, $sem2, &$report): void {
            // 1. Bobot Penilaian 40 / 30 / 30
            $setting = PengaturanPenilaian::first();
            if ($setting) {
                $old = "{$setting->bobot_tp}/{$setting->bobot_nh}/{$setting->bobot_sts}";
                $report[] = "Bobot PengaturanPenilaian #{$setting->id}: {$old} -> 40/30/30";
                if ($commit) {
                    $setting->update([
                        'bobot_tp' => 40,
                        'bobot_nh' => 30,
                        'bobot_sts' => 30,
                    ]);
                }
            } else {
                $report[] = 'Bobot PengaturanPenilaian: buat baru 40/30/30';
                if ($commit) {
                    PengaturanPenilaian::create([
                        'bobot_tp' => 40,
                        'bobot_nh' => 30,
                        'bobot_sts' => 30,
                        'nh_default_value' => 100.00,
                        'predikat_intervals' => PengaturanPenilaian::defaultIntervals(),
                    ]);
                }
            }

            // 2. Perbaikan typo nama mapel
            $mapelFixes = [
                'DPKT' => 'Dasar Program Keahlian Teknik Jaringan Komputer dan Telekomunikasi',
                'IPAS' => 'Projek Ilmu Pengetahuan Alam dan Sosial',
                'SEJA' => 'Sejarah',
            ];
            foreach ($mapelFixes as $kode => $newName) {
                $mapel = Mapel::where('kode', $kode)->first();
                if ($mapel && $mapel->nama !== $newName) {
                    $report[] = "Mapel {$kode}: \"{$mapel->nama}\" -> \"{$newName}\"";
                    if ($commit) {
                        $mapel->update(['nama' => $newName]);
                    }
                } elseif ($mapel) {
                    $report[] = "Mapel {$kode}: sudah sesuai (\"{$mapel->nama}\")";
                }
            }

            // 3. Struktur Kurikulum TA 2026/2027
            $kik = Mapel::where('kode', 'KIK')->first();
            $seni = Mapel::where('kode', 'SENI')->first();
            $jurusans = Jurusan::whereIn('kode', ['PPLG', 'TJKT', 'PMN', 'HTL'])->get();

            if ($kik) {
                $kikXSkCount = StrukturKurikulum::where('tahun_ajaran_id', $ta->id)
                    ->where('tingkat', 'X')
                    ->where('mapel_id', $kik->id)
                    ->count();
                $report[] = "StrukturKurikulum KIK tingkat X: hapus {$kikXSkCount} baris";
                if ($commit && $kikXSkCount > 0) {
                    StrukturKurikulum::where('tahun_ajaran_id', $ta->id)
                        ->where('tingkat', 'X')
                        ->where('mapel_id', $kik->id)
                        ->delete();
                }

                $kikXPms = PenugasanMengajar::where('mapel_id', $kik->id)
                    ->whereHas('rombel', fn ($q) => $q->where('tahun_ajaran_id', $ta->id)->where('tingkat', 'X'))
                    ->get();
                $deletedKikPm = 0;
                $skippedKikPm = 0;
                foreach ($kikXPms as $pm) {
                    $hasData = TujuanPembelajaran::where('penugasan_mengajar_id', $pm->id)->exists()
                        || NilaiSumatif::where('penugasan_mengajar_id', $pm->id)->exists()
                        || NilaiAkhir::where('penugasan_mengajar_id', $pm->id)->exists();
                    if (! $hasData) {
                        $deletedKikPm++;
                        if ($commit) {
                            $pm->delete();
                        }
                    } else {
                        $skippedKikPm++;
                    }
                }
                $report[] = "PenugasanMengajar KIK tingkat X kosong: hapus {$deletedKikPm} baris (dilewati berisi data: {$skippedKikPm})";
            }

            if ($seni) {
                $seniAdded = 0;
                foreach (['X', 'XI'] as $targetTingkat) {
                    foreach ($jurusans as $jurusan) {
                        $exists = StrukturKurikulum::where('tahun_ajaran_id', $ta->id)
                            ->where('jurusan_id', $jurusan->id)
                            ->where('tingkat', $targetTingkat)
                            ->where('mapel_id', $seni->id)
                            ->exists();
                        if (! $exists) {
                            $seniAdded++;
                        }
                        if ($commit) {
                            StrukturKurikulum::updateOrCreate(
                                [
                                    'tahun_ajaran_id' => $ta->id,
                                    'jurusan_id' => $jurusan->id,
                                    'tingkat' => $targetTingkat,
                                    'mapel_id' => $seni->id,
                                ],
                                [
                                    'jp_per_minggu' => 2,
                                    'jp_ganjil' => 2,
                                    'jp_genap' => 2,
                                    'urutan' => 6,
                                ]
                            );
                        }
                    }
                }
                $report[] = "StrukturKurikulum SENI tingkat X & XI: upsert " . ($jurusans->count() * 2) . " baris (baru: {$seniAdded})";
            }

            $sbCount = SeniBudaya::whereIn('kode', ['PADUS', 'MUSIK', 'RUPA', 'TARI', 'TEATER'])->count();
            $report[] = "SeniBudaya bobot penilaian: set 0% presensi + 100% asesmen pada {$sbCount} cabang";
            if ($commit && $sbCount > 0) {
                SeniBudaya::whereIn('kode', ['PADUS', 'MUSIK', 'RUPA', 'TARI', 'TEATER'])
                    ->update(['bobot_presensi' => 0, 'bobot_penilaian' => 100]);
            }

            // 4. Perbaikan PeriodeRapor
            $pr1 = PeriodeRapor::where('tahun_ajaran_id', $ta->id)->where('kode', '9M1')->first();
            if ($pr1 && $pr1->sebutan !== '9 Minggu ke-1') {
                $report[] = "PeriodeRapor 9M1 sebutan: \"{$pr1->sebutan}\" -> \"9 Minggu ke-1\"";
                if ($commit) {
                    $pr1->update(['sebutan' => '9 Minggu ke-1']);
                }
            }
            foreach (['9M3', '9M4'] as $genapKode) {
                $pr = PeriodeRapor::where('tahun_ajaran_id', $ta->id)->where('kode', $genapKode)->first();
                if ($pr && $pr->semester !== 'genap') {
                    $report[] = "PeriodeRapor {$genapKode} semester: \"{$pr->semester}\" -> \"genap\"";
                    if ($commit) {
                        $pr->update(['semester' => 'genap']);
                    }
                }
            }

            // 5. Bersihkan nilai_akhirs kosong stale & TP dummy id=3
            $staleNaIds = [];
            foreach (NilaiAkhir::whereNull('nilai_akhir')->get(['id', 'siswa_id', 'penugasan_mengajar_id']) as $na) {
                $hasSum = NilaiSumatif::where('siswa_id', $na->siswa_id)
                    ->where('penugasan_mengajar_id', $na->penugasan_mengajar_id)
                    ->exists();
                $hasFmt = NilaiFormatif::where('siswa_id', $na->siswa_id)
                    ->whereHas('tujuanPembelajaran', fn ($q) => $q->where('penugasan_mengajar_id', $na->penugasan_mengajar_id))
                    ->exists();
                if (! $hasSum && ! $hasFmt) {
                    $staleNaIds[] = $na->id;
                }
            }
            $report[] = 'NilaiAkhir kosong stale tanpa komponen mentah: hapus ' . count($staleNaIds) . ' baris';
            if ($commit && ! empty($staleNaIds)) {
                NilaiAkhir::whereIn('id', $staleNaIds)->delete();
            }

            $dummyTp = TujuanPembelajaran::find(3);
            if ($dummyTp && ! NilaiFormatif::where('tujuan_pembelajaran_id', 3)->exists()) {
                $report[] = "TP dummy #3 (\"{$dummyTp->kode}\"): hapus";
                if ($commit) {
                    $dummyTp->delete();
                }
            }

            // 6. Perbaikan 5 anomali siswa
            $affan = Siswa::where('nisn', '3101553063')->first();
            $ahmad = Siswa::where('nisn', '0101695348')->first();

            if ($affan) {
                $collision = Siswa::where('nipd', '12601283')->where('id', '!=', $affan->id)->exists();
                if ($collision) {
                    throw new \RuntimeException('NIPD 12601283 sudah digunakan oleh siswa lain selain Affan Dzaky.');
                }
                if ($affan->nipd !== '12601283') {
                    $report[] = "Siswa Affan Dzaky (#{$affan->id}): NIPD {$affan->nipd} -> 12601283";
                    if ($commit) {
                        $affan->update(['nipd' => '12601283']);
                    }
                } else {
                    $report[] = "Siswa Affan Dzaky (#{$affan->id}): NIPD sudah 12601283";
                }
            }

            if ($affan && $ahmad) {
                // Pulihkan Seni Budaya: Teater milik Ahmad Ghozali
                $teater = SeniBudaya::where('kode', 'TEATER')->first();
                if ($teater) {
                    $affanTeater = SeniBudayaAnggota::where('siswa_id', $affan->id)
                        ->where('seni_budaya_id', $teater->id)
                        ->where('semester_id', $sem1->id)
                        ->first();
                    $ahmadTeater = SeniBudayaAnggota::where('siswa_id', $ahmad->id)
                        ->where('seni_budaya_id', $teater->id)
                        ->where('semester_id', $sem1->id)
                        ->first();
                    if ($affanTeater && ! $ahmadTeater) {
                        $report[] = "SeniBudaya Teater (#{$affanTeater->id}): pindahkan dari Affan (#{$affan->id}) -> Ahmad Ghozali (#{$ahmad->id})";
                        if ($commit) {
                            $affanTeater->update(['siswa_id' => $ahmad->id]);
                        }
                    } elseif (! $ahmadTeater) {
                        $report[] = "SeniBudaya Teater: daftarkan Ahmad Ghozali (#{$ahmad->id})";
                        if ($commit) {
                            SeniBudayaAnggota::create([
                                'seni_budaya_id' => $teater->id,
                                'siswa_id' => $ahmad->id,
                                'semester_id' => $sem1->id,
                                'status_keanggotaan' => 'aktif',
                                'nilai_presensi' => 100.00,
                                'persentase_kehadiran' => 100.00,
                            ]);
                        }
                    } else {
                        $report[] = "SeniBudaya Teater: Ahmad Ghozali (#{$ahmad->id}) sudah terdaftar";
                    }
                }

                // Pulihkan Ekstrakurikuler: Basket milik Ahmad Ghozali
                $basket = Ekstrakurikuler::where('nama', 'Basket')->first();
                if ($basket) {
                    $affanBasket = EkstrakurikulerAnggota::where('siswa_id', $affan->id)
                        ->where('ekstrakurikuler_id', $basket->id)
                        ->where('semester_id', $sem1->id)
                        ->first();
                    $ahmadBasket = EkstrakurikulerAnggota::where('siswa_id', $ahmad->id)
                        ->where('ekstrakurikuler_id', $basket->id)
                        ->where('semester_id', $sem1->id)
                        ->first();
                    if ($affanBasket && ! $ahmadBasket) {
                        $report[] = "Ekskul Basket (#{$affanBasket->id}): pindahkan dari Affan (#{$affan->id}) -> Ahmad Ghozali (#{$ahmad->id})";
                        if ($commit) {
                            $affanBasket->update(['siswa_id' => $ahmad->id]);
                        }
                    } elseif (! $ahmadBasket) {
                        $report[] = "Ekskul Basket: daftarkan Ahmad Ghozali (#{$ahmad->id}) dengan STS 1 Cukup Baik";
                        if ($commit) {
                            EkstrakurikulerAnggota::create([
                                'ekstrakurikuler_id' => $basket->id,
                                'siswa_id' => $ahmad->id,
                                'semester_id' => $sem1->id,
                                'status_keanggotaan' => 'aktif',
                                'sts_1' => 78,
                                'nilai_presensi' => 100.00,
                                'persentase_kehadiran' => 100.00,
                                'nilai_angka' => 78,
                                'nilai_huruf' => 'Cukup Baik',
                                'deskripsi' => 'Menunjukkan partisipasi yang cukup baik dalam kegiatan Basket dan terus berkembang dalam latihan.',
                                'evaluations' => [
                                    'STS 1' => [
                                        'asesmen' => 78,
                                        'nilai_presensi' => 100,
                                        'nilai_akhir' => 78,
                                        'nilai_huruf' => 'Cukup Baik',
                                        'deskripsi' => 'Menunjukkan partisipasi yang cukup baik dalam kegiatan Basket dan terus berkembang dalam latihan.',
                                        'predikat_manual' => true,
                                    ],
                                ],
                            ]);
                        }
                    } else {
                        $report[] = "Ekskul Basket: Ahmad Ghozali (#{$ahmad->id}) sudah terdaftar";
                    }
                }
            }

            $akrom = Siswa::where('nipd', '12401094')->first();
            if ($akrom && $akrom->is_active) {
                $report[] = "Siswa Muhammad Akrom Mansur (#{$akrom->id}): is_active -> false (status sudah '{$akrom->status}')";
                if ($commit) {
                    $akrom->update(['is_active' => false]);
                }
            }

            $pindahNipds = ['12601274', '12501103', '12501111'];
            foreach ($pindahNipds as $nipd) {
                $s = Siswa::where('nipd', $nipd)->first();
                if ($s && ($s->is_active || $s->status !== 'pindah')) {
                    $report[] = "Siswa {$s->nama} ({$nipd}, #{$s->id}): status -> pindah, is_active -> false";
                    if ($commit) {
                        $s->update([
                            'status' => 'pindah',
                            'is_active' => false,
                        ]);
                    }
                }
            }

            // 7. Perbarui 5 TP Seni Budaya (SAS / 9M2, pertahankan TP STS 1 eksisting)
            $senbudSasTps = [
                'RUPA' => 'Menggambar dengan teknik siluet, continuous line drawing, dan subtractive drawing techniques.',
                'TARI' => 'Melakukan gerakan sebuah tarian bukan sekadar menghafal hitungan, tetapi juga dapat menjiwai setiap gerakan serta menyatukannya dengan irama.',
                'MUSIK' => 'Mengidentifikasi dan menjelaskan unsur-unsur musik (nada, irama, melodi, harmoni, timbre, tempo, dinamika) serta mengklasifikasikan instrumen berdasarkan sumber bunyi dan teknik mainnya.',
                'PADUS' => 'Menyanyikan lagu dengan penghayatan menggunakan salah satu jenis suara (Sopran, Alto, Tenor, Bass).',
                'TEATER' => 'Menganalisis penuh setiap unsur dalam sebuah naskah serta mempraktikkan dasar-dasar keaktoran.',
            ];
            foreach ($senbudSasTps as $kode => $desc) {
                $sb = SeniBudaya::where('kode', $kode)->first();
                if (! $sb) {
                    $report[] = "SeniBudaya {$kode}: tidak ditemukan di DB (dilewati)";
                    continue;
                }
                $tp = SeniBudayaTp::where('seni_budaya_id', $sb->id)
                    ->where('semester_id', $sem1->id)
                    ->where('target_asesmen', 'SAS')
                    ->first();
                if ($tp) {
                    $report[] = "SeniBudayaTp {$kode} SAS (#{$tp->id}): update deskripsi";
                    if ($commit) {
                        $tp->update(['deskripsi' => $desc, 'is_active' => true]);
                    }
                } else {
                    $report[] = "SeniBudayaTp {$kode} SAS: buat baru";
                    if ($commit) {
                        SeniBudayaTp::create([
                            'seni_budaya_id' => $sb->id,
                            'semester_id' => $sem1->id,
                            'kode' => 'TP 2',
                            'deskripsi' => $desc,
                            'target_asesmen' => 'SAS',
                            'urutan' => 2,
                            'is_active' => true,
                        ]);
                    }
                }
            }

            // 8. Ganti TP Semester 1 KKA & pindahkan TP #7 (9M3) ke Semester 2
            $kka = MapelPilihan::where('kode', 'KKA')->first();
            if ($kka) {
                if ($sem2) {
                    $stray9m3 = MapelPilihanTp::where('mapel_pilihan_id', $kka->id)
                        ->where('semester_id', $sem1->id)
                        ->whereIn('target_periode', ['9M3', '9M4'])
                        ->get();
                    if ($stray9m3->isNotEmpty()) {
                        $report[] = "KKA TP 9M3/9M4 di sem 1: pindahkan {$stray9m3->count()} baris (ID: {$stray9m3->pluck('id')->implode(',')}) ke sem {$sem2->id}";
                        if ($commit) {
                            MapelPilihanTp::whereIn('id', $stray9m3->pluck('id'))->update(['semester_id' => $sem2->id]);
                        }
                    }
                }

                $oldKkaSem1 = MapelPilihanTp::where('mapel_pilihan_id', $kka->id)
                    ->where('semester_id', $sem1->id)
                    ->whereIn('target_periode', ['9M1', '9M2'])
                    ->get();
                $oldKkaFmtCount = DB::table('nilai_mapil_formatifs')
                    ->whereIn('mapel_pilihan_tp_id', $oldKkaSem1->pluck('id')->all() ?: [0])
                    ->count();
                if ($oldKkaFmtCount > 0) {
                    throw new \RuntimeException("Terdapat {$oldKkaFmtCount} nilai formatif pada TP KKA Semester 1 lama; batalkan penghapusan.");
                }
                $report[] = "KKA TP Semester 1 (9M1/9M2): ganti {$oldKkaSem1->count()} TP lama dengan 4 TP baru";

                $newKkaTps = [
                    ['kode_tp' => 'TP 1', 'kode_ah' => 'AH 1', 'target_periode' => '9M1', 'urutan' => 1, 'lingkup_materi' => 'Literasi Digital dan Etika', 'deskripsi_tp' => 'Menerapkan prinsip literasi digital, keamanan informasi, serta etika pemanfaatan teknologi dan kecerdasan artifisial secara bertanggung jawab.'],
                    ['kode_tp' => 'TP 2', 'kode_ah' => 'AH 2', 'target_periode' => '9M1', 'urutan' => 2, 'lingkup_materi' => 'Prompt Engineering', 'deskripsi_tp' => 'Merancang dan menyempurnakan instruksi (prompt engineering) secara terstruktur dan efektif untuk menghasilkan keluaran kecerdasan artifisial yang akurat.'],
                    ['kode_tp' => 'TP 3', 'kode_ah' => 'AH 3', 'target_periode' => '9M2', 'urutan' => 3, 'lingkup_materi' => 'Konten Digital dengan AI', 'deskripsi_tp' => 'Memanfaatkan perangkat kecerdasan artifisial generatif untuk merancang dan membuat konten digital kreatif sesuai kebutuhan bidang keahlian.'],
                    ['kode_tp' => 'TP 4', 'kode_ah' => 'AH 4', 'target_periode' => '9M2', 'urutan' => 4, 'lingkup_materi' => 'Algoritma & Pemrograman Python', 'deskripsi_tp' => 'Menyusun algoritma dan mengimplementasikan dasar-dasar pemrograman Python (variabel, percabangan, dan perulangan) untuk menyelesaikan permasalahan sederhana.'],
                ];

                if ($commit) {
                    MapelPilihanTp::where('mapel_pilihan_id', $kka->id)
                        ->where('semester_id', $sem1->id)
                        ->whereIn('target_periode', ['9M1', '9M2'])
                        ->delete();
                    foreach ($newKkaTps as $row) {
                        MapelPilihanTp::create(array_merge($row, [
                            'mapel_pilihan_id' => $kka->id,
                            'semester_id' => $sem1->id,
                        ]));
                    }
                }

                $staleKkaAkhirCount = NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $kka->id)
                    ->where('semester_id', $sem1->id)
                    ->whereNull('nilai_akhir')
                    ->count();
                $report[] = "KKA nilai_mapil_akhirs kosong stale: hapus {$staleKkaAkhirCount} baris";
                if ($commit && $staleKkaAkhirCount > 0) {
                    NilaiMapelPilihanAkhir::where('mapel_pilihan_id', $kka->id)
                        ->where('semester_id', $sem1->id)
                        ->whereNull('nilai_akhir')
                        ->delete();
                }
            }
        };

        if ($commit) {
            DB::transaction($run);
        } else {
            $run();
        }

        foreach ($report as $line) {
            $this->line(' - ' . $line);
        }

        $this->newLine();
        if ($commit) {
            $this->info('Selesai: seluruh penyelarasan master telah disimpan ke database.');
        } else {
            $this->warn('Mode DRY-RUN: belum ada perubahan yang disimpan. Tambahkan --commit untuk menerapkan.');
        }

        return self::SUCCESS;
    }
}
