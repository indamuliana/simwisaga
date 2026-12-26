<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Akademik\Models\Semester;
use App\Modules\Kesiswaan\Models\Siswa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NilaiPklAkhir extends Model
{
    protected $table = 'nilai_pkl_akhirs';

    protected $guarded = ['id'];

    protected $casts = [
        'nilai_dudi' => 'decimal:2',
        'nilai_sidang' => 'decimal:2',
        'nilai_akhir' => 'decimal:2',
    ];

    public function penempatan(): BelongsTo
    {
        return $this->belongsTo(PklPenempatan::class, 'pkl_penempatan_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }
}
