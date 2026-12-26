<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Kepegawaian\Models\Pegawai;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NilaiPklSidang extends Model
{
    protected $table = 'nilai_pkl_sidangs';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal_sidang' => 'date',
        'rata_laporan' => 'decimal:2',
        'nilai_laporan' => 'decimal:2',
        'rata_presentasi' => 'decimal:2',
        'nilai_presentasi' => 'decimal:2',
        'rata_sikap' => 'decimal:2',
        'nilai_sikap' => 'decimal:2',
        'rata_tanya_jawab' => 'decimal:2',
        'nilai_tanya_jawab' => 'decimal:2',
        'nilai_sidang' => 'decimal:2',
    ];

    public function penempatan(): BelongsTo
    {
        return $this->belongsTo(PklPenempatan::class, 'pkl_penempatan_id');
    }

    public function penguji1(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'penguji_1_pegawai_id');
    }

    public function penguji2(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'penguji_2_pegawai_id');
    }
}
