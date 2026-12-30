<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Akademik\Models\Jurusan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PklDudi extends Model
{
    protected $table = 'pkl_dudis';

    protected $guarded = ['id'];

    public const RUANG_LINGKUP_OPTIONS = [
        'penyelarasan_kurikulum' => 'Penyelarasan kurikulum berbasis kompetensi sesuai kebutuhan DUDIKA',
        'sarana_prasarana' => 'Pengembangan sarana prasarana pembelajaran praktikum',
        'guru_tamu' => 'Penyediaan instruktur atau guru bidang tamu program kelas industri',
        'pkl_magang' => 'Praktek kerja lapangan (PKL) bagi siswa SMK dan pemagangan industri bagi guru',
        'rekrutmen' => 'Rekrutmen bagi lulusan SMK',
        'sertifikasi_ukk' => 'Sertifikasi dan Uji Kompetensi',
    ];

    public const RUANG_LINGKUP_SHORT_LABELS = [
        'penyelarasan_kurikulum' => 'Penyelarasan Kurikulum',
        'sarana_prasarana' => 'Sarana Prasarana',
        'guru_tamu' => 'Guru Tamu / Industri',
        'pkl_magang' => 'PKL & Magang Guru',
        'rekrutmen' => 'Rekrutmen Lulusan',
        'sertifikasi_ukk' => 'Sertifikasi & UKK',
    ];

    public const MOU_STATUS_LABELS = [
        'aktif' => 'Aktif',
        'akan_habis' => 'Akan Habis',
        'kadaluarsa' => 'Kadaluarsa',
        'tercatat' => 'Aktif (Tanpa Batas)',
        'belum_mou' => 'Belum MoU',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'ruang_lingkup' => 'array',
        'tahun_pertama_mou' => 'integer',
        'tanggal_mou' => 'date',
        'tahun_habis_mou' => 'integer',
    ];

    public function penempatans(): HasMany
    {
        return $this->hasMany(PklPenempatan::class, 'pkl_dudi_id');
    }

    public function jurusans(): BelongsToMany
    {
        return $this->belongsToMany(Jurusan::class, 'pkl_dudi_jurusan', 'pkl_dudi_id', 'jurusan_id')
            ->withTimestamps()
            ->orderBy('jurusans.id');
    }

    public function getLokasiRingkasAttribute(): string
    {
        return trim((string) ($this->kota ?: $this->alamat ?: '-'));
    }

    public function getRuangLingkupLabelsAttribute(): array
    {
        $selected = is_array($this->ruang_lingkup) ? $this->ruang_lingkup : [];
        $labels = [];
        foreach ($selected as $key) {
            if (isset(self::RUANG_LINGKUP_OPTIONS[$key])) {
                $labels[] = self::RUANG_LINGKUP_OPTIONS[$key];
            }
        }

        return $labels;
    }

    public function getRuangLingkupShortLabelsAttribute(): array
    {
        $selected = is_array($this->ruang_lingkup) ? $this->ruang_lingkup : [];
        $labels = [];
        foreach ($selected as $key) {
            if (isset(self::RUANG_LINGKUP_SHORT_LABELS[$key])) {
                $labels[] = self::RUANG_LINGKUP_SHORT_LABELS[$key];
            }
        }

        return $labels;
    }

    public function getMouStatusAttribute(): string
    {
        $currentYear = (int) now()->year;

        if ($this->tahun_habis_mou !== null) {
            if ($this->tahun_habis_mou > $currentYear) {
                return 'aktif';
            }
            if ($this->tahun_habis_mou === $currentYear) {
                return 'akan_habis';
            }

            return 'kadaluarsa';
        }

        if ($this->tanggal_mou !== null || $this->tahun_pertama_mou !== null) {
            return 'tercatat';
        }

        return 'belum_mou';
    }

    public function getMouStatusMetaAttribute(): array
    {
        $key = $this->mou_status;

        $badgeClass = match ($key) {
            'aktif' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/25',
            'tercatat' => 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/25',
            'akan_habis' => 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/25',
            'kadaluarsa' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/25',
            default => 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/25',
        };

        return [
            'key' => $key,
            'label' => self::MOU_STATUS_LABELS[$key] ?? 'Belum MoU',
            'badge_class' => $badgeClass,
        ];
    }

    /**
     * Ekstrak key ruang lingkup standar dari teks bebas (Excel / data legacy bidang_usaha).
     */
    public static function parseRuangLingkupFromText(?string $text): array
    {
        $raw = trim((string) ($text ?? ''));
        if ($raw === '') {
            return [];
        }

        $matched = [];
        $lower = mb_strtolower($raw);

        // Cocokkan key / label lengkap / label ringkas terlebih dahulu
        foreach (self::RUANG_LINGKUP_OPTIONS as $key => $label) {
            $short = self::RUANG_LINGKUP_SHORT_LABELS[$key] ?? '';
            if (
                str_contains($lower, $key)
                || str_contains($lower, mb_strtolower($label))
                || ($short !== '' && str_contains($lower, mb_strtolower($short)))
            ) {
                $matched[$key] = true;
            }
        }

        // Cocokkan kata kunci umum / legacy
        $patterns = [
            'penyelarasan_kurikulum' => '/penyelarasan|sinkronisasi\s+kurikulum/i',
            'sarana_prasarana' => '/sarana|prasarana|teaching\s+factory/i',
            'guru_tamu' => '/guru\s+tamu|instruktur|kelas\s+industri/i',
            'pkl_magang' => '/\bpkl\b|praktek\s+kerja\s+lapangan|praktik\s+kerja\s+lapangan|pemagangan/i',
            'rekrutmen' => '/rekrutmen/i',
            'sertifikasi_ukk' => '/sertifikasi|uji\s+kompetensi|\bukk\b/i',
        ];

        foreach ($patterns as $key => $pattern) {
            if (preg_match($pattern, $raw)) {
                $matched[$key] = true;
            }
        }

        $ordered = [];
        foreach (array_keys(self::RUANG_LINGKUP_OPTIONS) as $key) {
            if (isset($matched[$key])) {
                $ordered[] = $key;
            }
        }

        return $ordered;
    }

    /**
     * Ekstrak tahun pertama kali MoU dari teks legacy bidang_usaha.
     * Mengabaikan entri "Belum MoU" dan angka yang bukan tahun 4 digit valid (mis. typo "(202)").
     */
    public static function parseTahunPertamaMouFromLegacyText(?string $text): ?int
    {
        $raw = trim((string) ($text ?? ''));
        if ($raw === '' || ! preg_match('/\bmou\b/i', $raw)) {
            return null;
        }

        if (preg_match('/belum\s+mou/i', $raw)) {
            return null;
        }

        if (preg_match('/\bmou\b(.*)$/i', $raw, $segMatch)) {
            $mouSegment = $segMatch[1];
            if (preg_match('/\b(19\d{2}|20\d{2}|2100)\b/', $mouSegment, $yearMatch)) {
                return (int) $yearMatch[1];
            }
        }

        return null;
    }
}
