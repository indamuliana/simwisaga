<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Akademik\Models\Semester;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PklPeriode extends Model
{
    protected $table = 'pkl_periodes';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal_mulai_default' => 'date',
        'tanggal_selesai_default' => 'date',
        'bobot_dudi' => 'integer',
        'bobot_sidang' => 'integer',
        'kkm' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function penempatans(): HasMany
    {
        return $this->hasMany(PklPenempatan::class, 'pkl_periode_id');
    }
}
