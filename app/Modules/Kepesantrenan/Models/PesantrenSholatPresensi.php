<?php

namespace App\Modules\Kepesantrenan\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PesantrenSholatPresensi extends Model
{
    protected $table = 'pesantren_sholat_presensis';

    public const WAKTU_SHOLAT_OPTIONS = [
        'tahajud' => 'Tahajud',
        'maghrib' => 'Magrib',
        'isya' => 'Isya',
    ];

    public const STATUS_OPTIONS = [
        'H' => 'Hadir',
        'T' => 'Terlambat',
        'S' => 'Sakit',
        'I' => 'Izin',
        'A' => 'Alpa',
    ];

    protected $fillable = [
        'tanggal',
        'waktu_sholat',
        'catatan',
        'created_by',
    ];

    protected $casts = [
        'tanggal' => 'date',
    ];

    public static function waktuLabel(?string $waktu): string
    {
        if (! $waktu) {
            return '-';
        }

        $normalized = strtolower(trim($waktu));
        if ($normalized === 'magrib') {
            $normalized = 'maghrib';
        }

        return self::WAKTU_SHOLAT_OPTIONS[$normalized] ?? ucfirst($waktu);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PesantrenSholatPresensiDetail::class, 'presensi_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
