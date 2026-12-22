<?php

namespace App\Modules\Akademik\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class Rayon extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'nama',
        'wilayah_cakupan',
        'pembimbing_id',
        'pembimbing_nama_manual',
        'keterangan',
    ];

    public function pembimbing(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembimbing_id');
    }

    /**
     * Nama tampilan pembimbing rayon (prioritas: input manual, lalu Pegawai GTK, lalu nama akun User).
     */
    public function getNamaPembimbingAttribute(): ?string
    {
        $manual = trim((string) ($this->pembimbing_nama_manual ?? ''));
        if ($manual !== '') {
            return $manual;
        }

        if ($this->pembimbing) {
            return $this->pembimbing->pegawai?->nama_gelar
                ?: ($this->pembimbing->nama_lengkap ?? $this->pembimbing->name);
        }

        return null;
    }

    public function getIsPembimbingManualAttribute(): bool
    {
        return empty($this->pembimbing_id) && trim((string) ($this->pembimbing_nama_manual ?? '')) !== '';
    }

    public function siswas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Modules\Kesiswaan\Models\Siswa::class, 'rayon_id');
    }
}
