<?php

namespace App\Modules\Sistem\Models;

use App\Models\User;
use App\Modules\Kepegawaian\Models\Pegawai;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Contracts\Auditable;

class School extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $guarded = [];

    private const CACHE_KEY = 'school.current';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** Default sebelum identitas diisi di halaman Identitas Sekolah. */
    public static function defaults(): array
    {
        return [
            'nama' => 'SMK Wikrama 1 Garut',
            'nama_aplikasi' => 'SIRAGA',
            'kepanjangan_aplikasi' => 'Sistem Informasi Wikrama Garut',
        ];
    }

    /** Identitas sekolah aktif (di-cache; selalu mengembalikan objek). */
    public static function current(): self
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->first() ?? new static(static::defaults()));
    }

    public function logoSekolahUrl(): ?string
    {
        return $this->urlFor($this->logo_sekolah_path);
    }

    public function logoAplikasiUrl(): ?string
    {
        return $this->urlFor($this->logo_aplikasi_path);
    }

    public function kopSuratUrl(): ?string
    {
        return $this->urlFor($this->kop_surat_path);
    }

    /**
     * Resolusi nama & NIP Kepala Sekolah dengan prioritas:
     * 1. Identitas Sekolah (schools.kepala_sekolah_nama & kepala_sekolah_nip)
     * 2. GTK (Pegawai) / User aktif yang memiliki role "Kepala Sekolah"
     * 3. Placeholder garis tanda tangan ('.................................') dan NIP '-'
     *
     * @return array{nama: string, nip: string}
     */
    public function resolvedKepalaSekolah(): array
    {
        $configuredNip = filled($this->kepala_sekolah_nip) ? trim((string) $this->kepala_sekolah_nip) : null;

        if (filled($this->kepala_sekolah_nama)) {
            return [
                'nama' => trim((string) $this->kepala_sekolah_nama),
                'nip' => $configuredNip ?? '-',
            ];
        }

        $pegawai = Pegawai::query()
            ->where('is_active', true)
            ->whereHas('user', fn ($q) => $q
                ->where('is_active', true)
                ->whereHas('roles', fn ($rq) => $rq->where('name', 'Kepala Sekolah')))
            ->orderByDesc('id')
            ->first();

        if ($pegawai) {
            $nama = trim((string) ($pegawai->nama_gelar ?: $pegawai->nama_lengkap));
            if ($nama !== '') {
                return [
                    'nama' => $nama,
                    'nip' => $configuredNip ?? (filled($pegawai->nip) ? trim((string) $pegawai->nip) : '-'),
                ];
            }
        }

        $user = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($rq) => $rq->where('name', 'Kepala Sekolah'))
            ->orderByDesc('id')
            ->first();

        if ($user && filled($user->name)) {
            return [
                'nama' => trim((string) $user->name),
                'nip' => $configuredNip ?? '-',
            ];
        }

        return [
            'nama' => '.................................',
            'nip' => $configuredNip ?? '-',
        ];
    }

    public function resolvedKepalaSekolahNama(): string
    {
        return $this->resolvedKepalaSekolah()['nama'];
    }

    public function resolvedKepalaSekolahNip(): string
    {
        return $this->resolvedKepalaSekolah()['nip'];
    }

    public function getKepalaSekolahAttribute(): string
    {
        return $this->resolvedKepalaSekolahNama();
    }

    public function getNipKepsekAttribute(): string
    {
        return $this->resolvedKepalaSekolahNip();
    }

    public function getNamaKepalaSekolahAttribute(): string
    {
        return $this->resolvedKepalaSekolahNama();
    }

    public function getNipKepalaSekolahAttribute(): string
    {
        return $this->resolvedKepalaSekolahNip();
    }

    private function urlFor(?string $path): ?string
    {
        return $path && Storage::disk('public')->exists($path) ? asset('storage/' . ltrim($path, '/')) : null;
    }
}
