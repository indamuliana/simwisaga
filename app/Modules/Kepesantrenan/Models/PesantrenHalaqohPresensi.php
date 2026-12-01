<?php

namespace App\Modules\Kepesantrenan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PesantrenHalaqohPresensi extends Model
{
    protected $table = 'pesantren_halaqoh_presensis';

    public const SESI_OPTIONS = [
        'subuh' => "Ba'da Subuh",
        'jumat_malam' => "Jum'at Malam",
        'sabtu_sore' => 'Sabtu Sore',
        'sabtu_malam' => 'Sabtu Malam',
        'kegiatan' => 'Kajian Tambahan',
    ];

    public const STATUS_OPTIONS = [
        'H' => 'Hadir',
        'T' => 'Terlambat',
        'I' => 'Izin',
        'S' => 'Sakit',
        'A' => 'Alpa',
    ];

    protected $fillable = [
        'halaqoh_id',
        'tanggal',
        'waktu_sesi',
        'catatan',
    ];

    protected $casts = [
        'tanggal' => 'date',
    ];

    public static function sesiLabel(?string $sesi): string
    {
        if (! $sesi) {
            return '-';
        }

        $normalized = strtolower(trim($sesi));

        return self::SESI_OPTIONS[$normalized] ?? ucfirst($sesi);
    }

    public function halaqoh(): BelongsTo
    {
        return $this->belongsTo(PesantrenHalaqoh::class, 'halaqoh_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(PesantrenHalaqohPresensiDetail::class, 'presensi_id');
    }
}
