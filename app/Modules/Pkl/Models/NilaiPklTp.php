<?php

namespace App\Modules\Pkl\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NilaiPklTp extends Model
{
    protected $table = 'nilai_pkl_tps';

    protected $guarded = ['id'];

    protected $casts = [
        'skor' => 'decimal:2',
    ];

    public function penempatan(): BelongsTo
    {
        return $this->belongsTo(PklPenempatan::class, 'pkl_penempatan_id');
    }

    public function tp(): BelongsTo
    {
        return $this->belongsTo(PklTp::class, 'pkl_tp_id');
    }
}
