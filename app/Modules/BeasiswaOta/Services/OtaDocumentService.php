<?php

namespace App\Modules\BeasiswaOta\Services;

use App\Core\Services\QrCodeService;
use App\Modules\Akademik\Models\Semester;
use App\Modules\BeasiswaOta\Models\Alokasi;
use App\Modules\BeasiswaOta\Models\AlokasiDetail;
use App\Modules\BeasiswaOta\Models\DonasiMasuk;
use App\Modules\BeasiswaOta\Models\KelompokAnggota;
use App\Modules\BeasiswaOta\Models\OtaSetting;
use App\Modules\Kepesantrenan\Models\PesantrenHafalanSiswa;
use App\Modules\Kepesantrenan\Models\PesantrenSetoranHafalan;
use App\Modules\Kepesantrenan\Models\QuranSurah;
use App\Modules\Kepesantrenan\Services\HafalanRankService;
use App\Modules\Kepesantrenan\Services\QuranHelper;
use App\Modules\Kesiswaan\Models\RombelSiswa;
use App\Modules\Kesiswaan\Models\Siswa;
use App\Modules\Penilaian\Models\NilaiAkhir;
use App\Modules\Penilaian\Models\NilaiFormatif;
use App\Modules\Penilaian\Models\NilaiMapelPilihanAkhir;
use App\Modules\Penilaian\Models\NilaiSumatif;
use App\Modules\Pkl\Models\PklPenempatan;
use App\Modules\Rapor\Services\RaporScoreService;
use App\Modules\SeniBudaya\Models\SeniBudayaAnggota;
use App\Modules\Sistem\Models\School;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;

class OtaDocumentService
{
    /**
     * Konversi angka nominal ke kalimat terbilang Rupiah.
     */
    public static function terbilang(float $nilai): string
    {
        $nilai = abs($nilai);
        $huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        $hasil = '';

        if ($nilai < 12) {
            $hasil = ' ' . $huruf[(int) $nilai];
        } elseif ($nilai < 20) {
            $hasil = static::terbilang($nilai - 10) . ' Belas';
        } elseif ($nilai < 100) {
            $hasil = static::terbilang($nilai / 10) . ' Puluh ' . static::terbilang($nilai % 10);
        } elseif ($nilai < 200) {
            $hasil = ' Seratus ' . static::terbilang($nilai - 100);
        } elseif ($nilai < 1000) {
            $hasil = static::terbilang($nilai / 100) . ' Ratus ' . static::terbilang($nilai % 100);
        } elseif ($nilai < 2000) {
            $hasil = ' Seribu ' . static::terbilang($nilai - 1000);
        } elseif ($nilai < 1000000) {
            $hasil = static::terbilang($nilai / 1000) . ' Ribu ' . static::terbilang($nilai % 1000);
        } elseif ($nilai < 1000000000) {
            $hasil = static::terbilang($nilai / 1000000) . ' Juta ' . static::terbilang($nilai % 1000000);
        } elseif ($nilai < 1000000000000) {
            $hasil = static::terbilang($nilai / 1000000000) . ' Milyar ' . static::terbilang(fmod($nilai, 1000000000));
        } else {
            $hasil = static::terbilang($nilai / 1000000000000) . ' Triliun ' . static::terbilang(fmod($nilai, 1000000000000));
        }

        return trim(preg_replace('/\s+/', ' ', $hasil));
    }

    /**
     * Cetak Tanda Terima Uang Masuk Donasi.
     */
    public static function createTandaTerimaPdf(DonasiMasuk $donasi): DomPdfWrapper
    {
        $school = School::current();
        $terbilang = static::terbilang((float) $donasi->nominal) . ' Rupiah';

        $verifyUrl = route('beasiswa-ota.v', $donasi->nomor_transaksi);
        $qrCodeSvg = QrCodeService::rawSvg($verifyUrl, 100);
        $qrCodePng = QrCodeService::pngDataUri($verifyUrl, 180);

        $kopPath = null;
        if (!empty($school->kop_surat_path)) {
            $p1 = public_path('storage/' . $school->kop_surat_path);
            $p2 = storage_path('app/public/' . $school->kop_surat_path);
            if (file_exists($p1)) {
                $kopPath = $p1;
            } elseif (file_exists($p2)) {
                $kopPath = $p2;
            }
        }

        $bendaharaNama = trim((string) OtaSetting::get('bendahara_nama', ''));
        if ($bendaharaNama === '') {
            $bendaharaNama = 'Bendahara Program OTA';
        }

        $data = [
            'school' => $school,
            'donasi' => $donasi,
            'terbilang' => $terbilang,
            'bendaharaNama' => $bendaharaNama,
            'titimangsa' => OtaSetting::get('titimangsa_kota', 'Garut') . ', ' . $donasi->tanggal_donasi->translatedFormat('d F Y'),
            'verifyUrl' => $verifyUrl,
            'qrCodeSvg' => $qrCodeSvg,
            'qrCodePng' => $qrCodePng,
            'kopPath' => $kopPath,
        ];

        return Pdf::loadView('beasiswaota::pdf.tanda-terima', $data)
            ->setPaper('A5', 'landscape');
    }

    /**
     * Cetak Tanda Terima Kolektif per Batch Setoran Kelompok.
     */
    public static function createTandaTerimaKolektifPdf(string $batchKode): DomPdfWrapper
    {
        $school = School::current();
        $donasis = DonasiMasuk::with(['donatur', 'kelompok'])
            ->where('batch_kode', $batchKode)
            ->get();

        if ($donasis->isEmpty()) {
            abort(404, 'Data batch donasi tidak ditemukan.');
        }

        $first = $donasis->first();
        $totalNominal = (float) $donasis->sum('nominal');
        $terbilang = static::terbilang($totalNominal) . ' Rupiah';

        $verifyUrl = route('beasiswa-ota.v-kolektif', $batchKode);
        $qrCodePng = QrCodeService::pngDataUri($verifyUrl, 180);

        $kopPath = null;
        if (!empty($school->kop_surat_path)) {
            $p1 = public_path('storage/' . $school->kop_surat_path);
            $p2 = storage_path('app/public/' . $school->kop_surat_path);
            if (file_exists($p1)) {
                $kopPath = $p1;
            } elseif (file_exists($p2)) {
                $kopPath = $p2;
            }
        }

        $bendaharaNama = trim((string) OtaSetting::get('bendahara_nama', ''));
        if ($bendaharaNama === '') {
            $bendaharaNama = 'Bendahara Program OTA';
        }

        $data = [
            'school' => $school,
            'batchKode' => $batchKode,
            'first' => $first,
            'donasis' => $donasis,
            'totalNominal' => $totalNominal,
            'terbilang' => $terbilang,
            'bendaharaNama' => $bendaharaNama,
            'titimangsa' => OtaSetting::get('titimangsa_kota', 'Garut') . ', ' . $first->tanggal_donasi->translatedFormat('d F Y'),
            'verifyUrl' => $verifyUrl,
            'qrCodePng' => $qrCodePng,
            'kopPath' => $kopPath,
        ];

        return Pdf::loadView('beasiswaota::pdf.tanda-terima-kolektif', $data)
            ->setPaper('A4', 'portrait');
    }

    /**
     * Cetak Sertifikat Piagam Donatur.
     */
    public static function createSertifikatPdf(DonasiMasuk $donasi): DomPdfWrapper
    {
        $school = School::current();
        $bgPath = OtaSetting::get('certificate_bg_path');
        $bgBase64 = null;

        if ($bgPath) {
            $p1 = public_path('storage/' . $bgPath);
            $p2 = storage_path('app/public/' . $bgPath);
            $bgFile = file_exists($p1) ? $p1 : (file_exists($p2) ? $p2 : null);

            if ($bgFile) {
                $fileData = file_get_contents($bgFile);
                $type = pathinfo($bgFile, PATHINFO_EXTENSION);
                $bgBase64 = 'data:image/' . $type . ';base64,' . base64_encode($fileData);
            }
        }

        $terbilang = static::terbilang((float) $donasi->nominal) . ' Rupiah';

        $nomorSertifikat = sprintf(
            'OTA/SRT/%s/%04d',
            $donasi->tanggal_donasi->format('Y/m'),
            $donasi->id
        );

        $verifyUrl = route('beasiswa-ota.v-sertifikat', $donasi->id);
        $qrCodePng = QrCodeService::pngDataUri($verifyUrl, 160);

        $data = [
            'school' => $school,
            'donasi' => $donasi,
            'nomorSertifikat' => $nomorSertifikat,
            'terbilang' => $terbilang,
            'bgBase64' => $bgBase64,
            'kepsekNama' => $school?->kepala_sekolah_nama ?? OtaSetting::get('kepsek_nama', 'Kepala Sekolah'),
            'kepsekNip' => $school?->kepala_sekolah_nip ?? OtaSetting::get('kepsek_nip', '-'),
            'ketuaOtaNama' => OtaSetting::get('ketua_ota_nama', 'Koordinator OTA'),
            'titimangsa' => OtaSetting::get('titimangsa_kota', 'Garut') . ', ' . $donasi->tanggal_donasi->translatedFormat('d F Y'),
            'verifyUrl' => $verifyUrl,
            'qrCodePng' => $qrCodePng,
        ];

        return Pdf::loadView('beasiswaota::pdf.sertifikat-donatur', $data)
            ->setPaper('A4', 'landscape');
    }

    /**
     * Cetak Kwitansi Penyaluran Alokasi Beasiswa.
     */
    public static function createKwitansiPenyaluranPdf(Alokasi $alokasi): DomPdfWrapper
    {
        $school = School::current();
        $terbilang = static::terbilang((float) $alokasi->total_nominal) . ' Rupiah';

        $verifyUrl = route('beasiswa-ota.v-kwitansi', $alokasi->nomor_kwitansi);
        $qrCodePng = QrCodeService::pngDataUri($verifyUrl, 180);

        $kopPath = null;
        if (!empty($school->kop_surat_path)) {
            $p1 = public_path('storage/' . $school->kop_surat_path);
            $p2 = storage_path('app/public/' . $school->kop_surat_path);
            if (file_exists($p1)) {
                $kopPath = $p1;
            } elseif (file_exists($p2)) {
                $kopPath = $p2;
            }
        }

        $bendaharaNama = trim((string) OtaSetting::get('bendahara_nama', ''));
        if ($bendaharaNama === '') {
            $bendaharaNama = 'Bendahara Program OTA';
        }

        $capaianSiswa = static::buildCapaianSiswa($alokasi);
        $donasiMasukKelompok = static::buildDonasiMasukKelompok($alokasi);

        $data = [
            'school' => $school,
            'alokasi' => $alokasi,
            'terbilang' => $terbilang,
            'bendaharaNama' => $bendaharaNama,
            'kepsekNama' => $school?->kepala_sekolah_nama ?? OtaSetting::get('kepsek_nama', 'Kepala Sekolah'),
            'kepsekNip' => $school?->kepala_sekolah_nip ?? OtaSetting::get('kepsek_nip', '-'),
            'titimangsa' => OtaSetting::get('titimangsa_kota', 'Garut') . ', ' . $alokasi->tanggal_alokasi->translatedFormat('d F Y'),
            'verifyUrl' => $verifyUrl,
            'qrCodePng' => $qrCodePng,
            'kopPath' => $kopPath,
            'capaianSiswa' => $capaianSiswa,
            'donasiMasukKelompok' => $donasiMasukKelompok,
        ];

        return Pdf::loadView('beasiswaota::pdf.kwitansi-penyaluran', $data)
            ->setPaper('A4', 'portrait');
    }

    /**
     * Rekap data donasi masuk per donatur untuk periode semester alokasi rutin kelompok.
     * Digunakan hanya pada PDF cetak kwitansi (tidak ditampilkan pada verifikasi QR publik).
     */
    public static function buildDonasiMasukKelompok(Alokasi $alokasi): array
    {
        $alokasi->loadMissing(['kelompok', 'semester.tahunAjaran', 'tahunAjaran']);

        if ($alokasi->tipe_alokasi !== 'rutin_semester' || ! $alokasi->kelompok_id) {
            return [
                'rows' => [],
                'total' => 0.0,
                'periode_label' => null,
            ];
        }

        $semester = $alokasi->semester;
        $ta = $semester?->tahunAjaran ?? $alokasi->tahunAjaran;
        $tahunAjaranId = $semester?->tahun_ajaran_id ?? $alokasi->tahun_ajaran_id;

        if ($semester) {
            $isGanjil = ! str_contains(strtolower((string) $semester->semester), 'genap');
        } elseif ($alokasi->tanggal_alokasi) {
            $isGanjil = ((int) $alokasi->tanggal_alokasi->month) >= 7;
        } else {
            $isGanjil = true;
        }

        $semesterYear = $alokasi->tanggal_alokasi?->year ?? (int) date('Y');
        if ($ta && str_contains((string) $ta->nama, '/')) {
            $parts = explode('/', (string) $ta->nama);
            $parsedYear = $isGanjil ? (int) trim($parts[0]) : (int) trim($parts[1]);
            if ($parsedYear > 0) {
                $semesterYear = $parsedYear;
            }
        }

        $months = $isGanjil ? [7, 8, 9, 10, 11, 12] : [1, 2, 3, 4, 5, 6];
        $targetMonthKeys = array_map(fn (int $m) => sprintf('%04d-%02d', $semesterYear, $m), $months);
        $periodeLabel = ($isGanjil ? 'Juli - Desember ' : 'Januari - Juni ') . $semesterYear;

        $donasis = DonasiMasuk::with('donatur')
            ->where('kelompok_id', $alokasi->kelompok_id)
            ->when($tahunAjaranId, function ($q) use ($tahunAjaranId) {
                $q->where(function ($sub) use ($tahunAjaranId) {
                    $sub->where('tahun_ajaran_id', $tahunAjaranId)
                        ->orWhereNull('tahun_ajaran_id');
                });
            })
            ->orderBy('tanggal_donasi')
            ->orderBy('id')
            ->get();

        $komitmenMap = KelompokAnggota::where('kelompok_id', $alokasi->kelompok_id)
            ->pluck('nominal_komitmen', 'donatur_id')
            ->map(fn ($v) => (float) $v)
            ->all();

        $grouped = [];

        foreach ($donasis as $donasi) {
            $nominal = (float) $donasi->nominal;
            if ($nominal <= 0) {
                continue;
            }

            $donaturId = (int) $donasi->donatur_id;
            $donaturNama = $donasi->donatur?->nama ?? ('Donatur #' . $donaturId);

            if (is_array($donasi->periode_bulan) && ! empty($donasi->periode_bulan)) {
                $paidMonths = array_values(array_unique(array_map('strval', $donasi->periode_bulan)));
                $totalTxMonths = count($paidMonths);
                $matchedMonths = array_values(array_intersect($paidMonths, $targetMonthKeys));

                if (empty($matchedMonths)) {
                    continue;
                }

                $matchedCount = count($matchedMonths);
                $portionNominal = ($matchedCount === $totalTxMonths)
                    ? $nominal
                    : round($nominal * ($matchedCount / $totalTxMonths), 2);

                if (! isset($grouped[$donaturId])) {
                    $grouped[$donaturId] = [
                        'donatur_id' => $donaturId,
                        'nama_donatur' => $donaturNama,
                        'months' => [],
                        'legacy_months' => 0,
                        'total' => 0.0,
                    ];
                }

                $grouped[$donaturId]['months'] = array_merge($grouped[$donaturId]['months'], $matchedMonths);
                $grouped[$donaturId]['total'] += $portionNominal;
            } else {
                if ($tahunAjaranId && $donasi->tahun_ajaran_id && (int) $donasi->tahun_ajaran_id !== (int) $tahunAjaranId) {
                    continue;
                }

                $txBulanCount = max(1, (int) ($donasi->jumlah_bulan ?? 1));

                if ($txBulanCount > 6) {
                    $portionMonths = $isGanjil
                        ? min(6, $txBulanCount)
                        : max(0, min(6, $txBulanCount - 6));

                    if ($portionMonths <= 0) {
                        continue;
                    }

                    $portionNominal = round($nominal * ($portionMonths / $txBulanCount), 2);
                } else {
                    if (! $donasi->tanggal_donasi) {
                        continue;
                    }

                    $txIsGanjil = ((int) $donasi->tanggal_donasi->month) >= 7;
                    $matchesTa = $tahunAjaranId && (int) $donasi->tahun_ajaran_id === (int) $tahunAjaranId;
                    $matchesYear = (int) $donasi->tanggal_donasi->year === $semesterYear;

                    if ($txIsGanjil !== $isGanjil || (! $matchesTa && ! $matchesYear)) {
                        continue;
                    }

                    $portionMonths = $txBulanCount;
                    $portionNominal = $nominal;
                }

                if (! isset($grouped[$donaturId])) {
                    $grouped[$donaturId] = [
                        'donatur_id' => $donaturId,
                        'nama_donatur' => $donaturNama,
                        'months' => [],
                        'legacy_months' => 0,
                        'total' => 0.0,
                    ];
                }

                $grouped[$donaturId]['legacy_months'] += $portionMonths;
                $grouped[$donaturId]['total'] += $portionNominal;
            }
        }

        $rows = [];
        foreach ($grouped as $donaturId => $entry) {
            $total = round((float) $entry['total'], 2);
            if ($total <= 0) {
                continue;
            }

            $jumlahBulan = count(array_unique($entry['months'])) + (int) $entry['legacy_months'];
            $jumlahBulan = max(1, $jumlahBulan);
            $besaranBulanan = $jumlahBulan > 0
                ? round($total / $jumlahBulan, 2)
                : (float) ($komitmenMap[$donaturId] ?? $total);

            $rows[] = [
                'donatur_id' => $entry['donatur_id'],
                'nama_donatur' => $entry['nama_donatur'],
                'besaran_bulanan' => $besaranBulanan,
                'jumlah_bulan' => $jumlahBulan,
                'total' => $total,
            ];
        }

        usort($rows, fn (array $a, array $b) => strcasecmp($a['nama_donatur'], $b['nama_donatur']));

        return [
            'rows' => $rows,
            'total' => round(array_sum(array_column($rows, 'total')), 2),
            'periode_label' => $periodeLabel,
        ];
    }

    /**
     * Format kolom Bulan / Periode untuk rincian alokasi beasiswa.
     * Komponen non-bulanan (mis. Cicilan DSP) menampilkan rentang semester "Juli - Desember YYYY" atau "Januari - Juni YYYY".
     */
    public static function formatDetailPeriode(AlokasiDetail $item, ?Alokasi $alokasi = null): string
    {
        $bulan = trim((string) ($item->bulan ?? ''));

        if ($bulan !== '') {
            if (str_contains($bulan, '-') || str_starts_with(strtolower($bulan), 'bulan ')) {
                if (preg_match('/\b\d{4}\b/', $bulan)) {
                    return $bulan;
                }

                return $item->tahun ? "{$bulan} {$item->tahun}" : $bulan;
            }

            return trim("Bulan {$bulan} " . ($item->tahun ?? ''));
        }

        $alokasi = $alokasi ?? $item->alokasi;
        if ($alokasi && $alokasi->semester_id) {
            $alokasi->loadMissing('semester.tahunAjaran');
        }

        $semester = $alokasi?->semester;
        if ($semester) {
            $isGanjil = ! str_contains(strtolower((string) $semester->semester), 'genap');
        } elseif ($alokasi?->tanggal_alokasi) {
            $isGanjil = ((int) $alokasi->tanggal_alokasi->month) >= 7;
        } else {
            return '-';
        }

        $tahun = $item->tahun ? (int) $item->tahun : null;
        if (! $tahun && $semester?->tahunAjaran && str_contains((string) $semester->tahunAjaran->nama, '/')) {
            $parts = explode('/', (string) $semester->tahunAjaran->nama);
            $parsedYear = $isGanjil ? (int) trim($parts[0]) : (int) trim($parts[1]);
            if ($parsedYear > 0) {
                $tahun = $parsedYear;
            }
        }
        if (! $tahun && $alokasi?->tanggal_alokasi) {
            $tahun = (int) $alokasi->tanggal_alokasi->year;
        }

        $range = $isGanjil ? 'Juli - Desember' : 'Januari - Juni';

        return $tahun ? "{$range} {$tahun}" : $range;
    }

    /**
     * Susun data tabel Capaian Akademik dan Non-Akademik siswa untuk kwitansi & verifikasi QR.
     */
    public static function buildCapaianSiswa(Alokasi $alokasi): array
    {
        $alokasi->loadMissing(['siswa.rombel', 'semester.tahunAjaran']);

        if (! $alokasi->siswa) {
            return [
                'hafalan' => [
                    'jenis' => 'Capaian Hafalan',
                    'keterangan' => 'Belum ada data hafalan',
                    'summary' => null,
                    'per_juz' => [],
                    'latest_setoran' => null,
                    'juz_tuntas_count' => 0,
                    'total_ayat' => 0,
                    'has_data' => false,
                ],
                'rapor' => [
                    'jenis' => 'Rata-rata Nilai Rapor',
                    'keterangan' => 'Belum ada nilai rapor',
                    'has_data' => false,
                    'rata_rata' => null,
                    'semester_label' => null,
                ],
            ];
        }

        return [
            'hafalan' => static::resolveCapaianHafalan($alokasi->siswa),
            'rapor' => static::resolveRataRataNilaiRapor($alokasi->siswa, $alokasi->semester),
        ];
    }

    protected static function resolveCapaianHafalan(Siswa $siswa): array
    {
        $hafalanRows = PesantrenHafalanSiswa::where('siswa_id', $siswa->id)
            ->get(['surah_id', 'ayat_number']);
        $totalAyat = $hafalanRows->count();

        $latestSetoran = PesantrenSetoranHafalan::with('surah')
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if ($totalAyat === 0 && ! $latestSetoran) {
            return [
                'jenis' => 'Capaian Hafalan',
                'keterangan' => 'Belum ada data hafalan',
                'summary' => null,
                'per_juz' => [],
                'latest_setoran' => null,
                'juz_tuntas_count' => 0,
                'total_ayat' => 0,
                'has_data' => false,
            ];
        }

        $allSurahs = QuranHelper::getAllSurahs();
        $surahNames = [];
        foreach ($allSurahs as $nomor => $info) {
            $surahNames[(int) $nomor] = (string) $info['nama'];
        }
        $dbSurahNames = QuranSurah::pluck('nama_latin', 'nomor_surah');
        foreach ($dbSurahNames as $nomor => $namaLatin) {
            if (filled($namaLatin)) {
                $surahNames[(int) $nomor] = (string) $namaLatin;
            }
        }

        $perJuz = [];
        $juzTuntasCount = 0;

        if ($totalAyat > 0) {
            $memorizedMap = [];
            foreach ($hafalanRows as $row) {
                $memorizedMap["{$row->surah_id}_{$row->ayat_number}"] = true;
            }

            for ($juz = 1; $juz <= 30; $juz++) {
                $sections = QuranHelper::getJuzSections($juz);
                $juzTotal = 0;
                $juzMemorized = 0;
                $surahsInJuz = [];

                foreach ($sections as $sec) {
                    $secSurahId = (int) $sec['surah'];
                    $secStart = (int) $sec['start'];
                    $secEnd = (int) $sec['end'];
                    $juzTotal += ($secEnd - $secStart + 1);

                    $countInSec = 0;
                    for ($a = $secStart; $a <= $secEnd; $a++) {
                        if (isset($memorizedMap["{$secSurahId}_{$a}"])) {
                            $countInSec++;
                        }
                    }

                    if ($countInSec > 0) {
                        $juzMemorized += $countInSec;
                        $surahsInJuz[] = [
                            'surah_id' => $secSurahId,
                            'nama' => $surahNames[$secSurahId] ?? ('Surah #' . $secSurahId),
                            'ayat_count' => $countInSec,
                        ];
                    }
                }

                if ($juzMemorized === 0) {
                    continue;
                }

                $isTuntas = ($juzTotal > 0 && $juzMemorized >= $juzTotal);
                if ($isTuntas) {
                    $juzTuntasCount++;
                    $text = 'Juz ' . $juz . ': Tuntas (' . number_format($juzTotal, 0, ',', '.') . ' ayat)';
                } else {
                    $surahTexts = array_map(
                        fn (array $s) => 'QS. ' . $s['nama'] . ' (' . number_format($s['ayat_count'], 0, ',', '.') . ' ayat)',
                        $surahsInJuz
                    );
                    $text = 'Juz ' . $juz
                        . ' (' . number_format($juzMemorized, 0, ',', '.') . '/' . number_format($juzTotal, 0, ',', '.') . ' ayat): '
                        . implode(', ', $surahTexts);
                }

                $perJuz[] = [
                    'juz' => $juz,
                    'memorized_ayat' => $juzMemorized,
                    'total_ayat' => $juzTotal,
                    'is_tuntas' => $isTuntas,
                    'surahs' => $surahsInJuz,
                    'text' => $text,
                ];
            }
        } else {
            // Fallback ketika pesantren_hafalan_siswas kosong namun log setoran ada
            $setorans = PesantrenSetoranHafalan::with('surah')
                ->where('siswa_id', $siswa->id)
                ->get();

            $byJuz = [];
            $totalAyat = 0;

            foreach ($setorans as $st) {
                $surahId = (int) $st->surah_id;
                $ayatCount = (int) ($st->total_ayat ?: max(0, (int) $st->ayat_akhir - (int) $st->ayat_awal + 1));
                if ($ayatCount <= 0) {
                    continue;
                }
                $totalAyat += $ayatCount;
                $juz = (int) ($allSurahs[$surahId]['juz_start'] ?? 1);
                $nama = $st->surah?->nama_latin ?? ($surahNames[$surahId] ?? ('Surah #' . $surahId));

                if (! isset($byJuz[$juz][$surahId])) {
                    $byJuz[$juz][$surahId] = [
                        'surah_id' => $surahId,
                        'nama' => $nama,
                        'ayat_count' => 0,
                    ];
                }
                $byJuz[$juz][$surahId]['ayat_count'] += $ayatCount;
            }

            ksort($byJuz);
            foreach ($byJuz as $juz => $surahMap) {
                $surahsInJuz = array_values($surahMap);
                $juzMemorized = array_sum(array_column($surahsInJuz, 'ayat_count'));
                $juzTotal = QuranHelper::getJuzTotalAyat((int) $juz);
                $surahTexts = array_map(
                    fn (array $s) => 'QS. ' . $s['nama'] . ' (' . number_format($s['ayat_count'], 0, ',', '.') . ' ayat)',
                    $surahsInJuz
                );
                $text = 'Juz ' . $juz
                    . ' (' . number_format($juzMemorized, 0, ',', '.') . ($juzTotal > 0 ? '/' . number_format($juzTotal, 0, ',', '.') : '') . ' ayat): '
                    . implode(', ', $surahTexts);

                $perJuz[] = [
                    'juz' => (int) $juz,
                    'memorized_ayat' => $juzMemorized,
                    'total_ayat' => $juzTotal,
                    'is_tuntas' => false,
                    'surahs' => $surahsInJuz,
                    'text' => $text,
                ];
            }
        }

        $summary = $juzTuntasCount > 0
            ? 'Total: ' . $juzTuntasCount . ' Juz Tuntas (' . number_format($totalAyat, 0, ',', '.') . ' Ayat)'
            : 'Total: ' . number_format($totalAyat, 0, ',', '.') . ' Ayat (Belum mencapai 1 Juz)';

        $latestSetoranText = null;
        if ($latestSetoran) {
            $surahNama = $latestSetoran->surah?->nama_latin ?? ($surahNames[(int) $latestSetoran->surah_id] ?? ('Surah #' . $latestSetoran->surah_id));
            $ayatRange = $latestSetoran->ayat_awal === $latestSetoran->ayat_akhir
                ? (string) $latestSetoran->ayat_awal
                : "{$latestSetoran->ayat_awal}-{$latestSetoran->ayat_akhir}";
            $tgl = $latestSetoran->tanggal?->copy()->locale('id')->translatedFormat('d M Y');
            $latestSetoranText = 'Setoran terakhir: QS. ' . $surahNama . ' ayat ' . $ayatRange . ($tgl ? " ({$tgl})" : '');
        } elseif ($totalAyat > 0) {
            $latestHafalan = PesantrenHafalanSiswa::with('surah')
                ->where('siswa_id', $siswa->id)
                ->orderByDesc('tanggal_hafal')
                ->orderByDesc('id')
                ->first();

            if ($latestHafalan) {
                $surahNama = $latestHafalan->surah?->nama_latin ?? ($surahNames[(int) $latestHafalan->surah_id] ?? ('Surah #' . $latestHafalan->surah_id));
                $tgl = $latestHafalan->tanggal_hafal?->copy()->locale('id')->translatedFormat('d M Y');
                $latestSetoranText = 'Setoran terakhir: QS. ' . $surahNama . ' ayat ' . $latestHafalan->ayat_number . ($tgl ? " ({$tgl})" : '');
            }
        }

        $lines = array_values(array_filter(array_merge(
            [$summary],
            array_column($perJuz, 'text'),
            [$latestSetoranText]
        )));

        return [
            'jenis' => 'Capaian Hafalan',
            'keterangan' => implode("\n", $lines),
            'summary' => $summary,
            'per_juz' => $perJuz,
            'latest_setoran' => $latestSetoranText,
            'juz_tuntas_count' => $juzTuntasCount,
            'total_ayat' => $totalAyat,
            'has_data' => true,
        ];
    }

    protected static function resolveRataRataNilaiRapor(Siswa $siswa, ?Semester $preferredSemester): array
    {
        $raporService = new RaporScoreService();
        $resolvedAvg = null;
        $resolvedSemester = null;

        if ($preferredSemester) {
            $preferredSemester->loadMissing('tahunAjaran');
            $avg = static::calculatePemerintahSemesterAverage($raporService, $siswa, $preferredSemester);
            if ($avg !== null) {
                $resolvedAvg = $avg;
                $resolvedSemester = $preferredSemester;
            }
        }

        if ($resolvedAvg === null) {
            $candidateIds = static::findCandidateSemesterIdsForSiswa($siswa->id);
            if ($preferredSemester) {
                $candidateIds = array_values(array_filter(
                    $candidateIds,
                    fn (int $id) => $id !== (int) $preferredSemester->id
                ));
            }

            if (! empty($candidateIds)) {
                $candidates = Semester::with('tahunAjaran')
                    ->whereIn('id', $candidateIds)
                    ->get()
                    ->sortByDesc(function (Semester $sem) {
                        $ta = (string) ($sem->tahunAjaran?->nama ?? '');
                        $semOrder = str_contains(strtolower((string) $sem->semester), 'genap') ? 2 : 1;
                        return [$ta, $semOrder, (int) $sem->id];
                    })
                    ->values();

                foreach ($candidates as $sem) {
                    $avg = static::calculatePemerintahSemesterAverage($raporService, $siswa, $sem);
                    if ($avg !== null) {
                        $resolvedAvg = $avg;
                        $resolvedSemester = $sem;
                        break;
                    }
                }
            }
        }

        if ($resolvedAvg === null || ! $resolvedSemester) {
            return [
                'jenis' => 'Rata-rata Nilai Rapor',
                'keterangan' => 'Belum ada nilai rapor',
                'has_data' => false,
                'rata_rata' => null,
                'semester_label' => null,
            ];
        }

        $semLabel = trim('Semester ' . ucfirst(strtolower((string) $resolvedSemester->semester)) . ' ' . ($resolvedSemester->tahunAjaran?->nama ?? ''));

        return [
            'jenis' => 'Rata-rata Nilai Rapor',
            'keterangan' => number_format($resolvedAvg, 2, ',', '.') . " ({$semLabel})",
            'has_data' => true,
            'rata_rata' => $resolvedAvg,
            'semester_label' => $semLabel,
        ];
    }

    protected static function findCandidateSemesterIdsForSiswa(int $siswaId): array
    {
        $ids = collect();

        $ids = $ids->merge(
            NilaiAkhir::query()
                ->join('penugasan_mengajars', 'penugasan_mengajars.id', '=', 'nilai_akhirs.penugasan_mengajar_id')
                ->where('nilai_akhirs.siswa_id', $siswaId)
                ->whereNotNull('penugasan_mengajars.semester_id')
                ->distinct()
                ->pluck('penugasan_mengajars.semester_id')
        );

        $ids = $ids->merge(
            NilaiFormatif::query()
                ->join('tujuan_pembelajarans', 'tujuan_pembelajarans.id', '=', 'nilai_formatifs.tujuan_pembelajaran_id')
                ->join('penugasan_mengajars', 'penugasan_mengajars.id', '=', 'tujuan_pembelajarans.penugasan_mengajar_id')
                ->where('nilai_formatifs.siswa_id', $siswaId)
                ->whereNotNull('penugasan_mengajars.semester_id')
                ->distinct()
                ->pluck('penugasan_mengajars.semester_id')
        );

        $ids = $ids->merge(
            NilaiSumatif::query()
                ->join('penugasan_mengajars', 'penugasan_mengajars.id', '=', 'nilai_sumatifs.penugasan_mengajar_id')
                ->where('nilai_sumatifs.siswa_id', $siswaId)
                ->whereNotNull('penugasan_mengajars.semester_id')
                ->distinct()
                ->pluck('penugasan_mengajars.semester_id')
        );

        $ids = $ids->merge(
            NilaiMapelPilihanAkhir::query()
                ->where('siswa_id', $siswaId)
                ->whereNotNull('semester_id')
                ->distinct()
                ->pluck('semester_id')
        );

        $ids = $ids->merge(
            SeniBudayaAnggota::query()
                ->where('siswa_id', $siswaId)
                ->whereNotNull('semester_id')
                ->distinct()
                ->pluck('semester_id')
        );

        $ids = $ids->merge(
            PklPenempatan::query()
                ->where('siswa_id', $siswaId)
                ->whereNotNull('semester_id')
                ->distinct()
                ->pluck('semester_id')
        );

        return $ids->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected static function calculatePemerintahSemesterAverage(RaporScoreService $raporService, Siswa $siswa, Semester $semester): ?float
    {
        $siswaForSemester = clone $siswa;

        $rr = RombelSiswa::with('rombel')
            ->where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $semester->tahun_ajaran_id)
            ->first();

        if ($rr && $rr->rombel) {
            $siswaForSemester->rombel_id = $rr->rombel_id;
            $siswaForSemester->setRelation('rombel', $rr->rombel);
        } elseif ($siswa->rombel?->tahun_ajaran_id !== $semester->tahun_ajaran_id) {
            $historicalRombel = NilaiAkhir::with('penugasanMengajar.rombel')
                ->where('siswa_id', $siswa->id)
                ->whereHas('penugasanMengajar', fn ($q) => $q->where('semester_id', $semester->id))
                ->first()
                ?->penugasanMengajar
                ?->rombel;

            if ($historicalRombel) {
                $siswaForSemester->rombel_id = $historicalRombel->id;
                $siswaForSemester->setRelation('rombel', $historicalRombel);
            }
        }

        $records = $raporService->getPemerintahAcademicRecords($siswaForSemester, $semester);

        $scores = $records
            ->filter(fn ($row) => isset($row->nilai_akhir) && $row->nilai_akhir !== null && is_numeric($row->nilai_akhir))
            ->map(fn ($row) => (float) $row->nilai_akhir)
            ->values();

        if ($scores->isEmpty()) {
            return null;
        }

        return round((float) $scores->avg(), 2);
    }
}
