<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PklPenempatan extends Model
{
    protected $table = 'pkl_penempatans';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'durasi_bulan' => 'decimal:1',
        'sakit' => 'integer',
        'izin' => 'integer',
        'alpa' => 'integer',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PklPeriode::class, 'pkl_periode_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function dudi(): BelongsTo
    {
        return $this->belongsTo(PklDudi::class, 'pkl_dudi_id');
    }

    public function pembimbing(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pembimbing_pegawai_id');
    }

    public function nilaiTps(): HasMany
    {
        return $this->hasMany(NilaiPklTp::class, 'pkl_penempatan_id');
    }

    public function nilaiSidang(): HasOne
    {
        return $this->hasOne(NilaiPklSidang::class, 'pkl_penempatan_id');
    }

    public function nilaiAkhir(): HasOne
    {
        return $this->hasOne(NilaiPklAkhir::class, 'pkl_penempatan_id');
    }

    public function getNamaPembimbingAttribute(): string
    {
        if ($this->pembimbing) {
            return $this->pembimbing->nama_gelar ?: $this->pembimbing->nama_lengkap;
        }

        return trim((string) ($this->pembimbing_nama_manual ?? '')) ?: '-';
    }

    public function getDurasiBulanEfektifAttribute(): ?float
    {
        if ($this->durasi_bulan !== null && (float) $this->durasi_bulan > 0) {
            return round((float) $this->durasi_bulan, 1);
        }

        if ($this->tanggal_mulai && $this->tanggal_selesai) {
            $start = Carbon::parse($this->tanggal_mulai);
            $end = Carbon::parse($this->tanggal_selesai);
            if ($end->gte($start)) {
                $days = $start->diffInDays($end) + 1;
                return round($days / 30, 1);
            }
        }

        return null;
    }

    public function getDurasiLabelAttribute(): string
    {
        $bulan = $this->durasi_bulan_efektif;
        if ($bulan === null) {
            return '-';
        }

        $formatted = fmod($bulan, 1.0) === 0.0 ? (string) (int) $bulan : str_replace('.', ',', number_format($bulan, 1));
        return $formatted . ' bulan';
    }

    public function getLokasiDudiAttribute(): string
    {
        return $this->dudi?->lokasi_ringkas ?? '-';
    }
}
