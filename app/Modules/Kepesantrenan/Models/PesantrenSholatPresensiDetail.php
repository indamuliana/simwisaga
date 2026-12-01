<?php

namespace App\Modules\Kepesantrenan\Models;

use App\Modules\Kesiswaan\Models\Siswa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesantrenSholatPresensiDetail extends Model
{
    protected $table = 'pesantren_sholat_presensi_details';

    protected $fillable = [
        'presensi_id',
        'siswa_id',
        'status',
        'catatan',
    ];

    public function presensi(): BelongsTo
    {
        return $this->belongsTo(PesantrenSholatPresensi::class, 'presensi_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }
}
