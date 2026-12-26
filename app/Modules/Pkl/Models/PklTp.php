<?php

namespace App\Modules\Pkl\Models;

use App\Modules\Akademik\Models\Jurusan;
use App\Modules\Akademik\Models\Semester;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PklTp extends Model
{
    protected $table = 'pkl_tps';

    protected $guarded = ['id'];

    protected $casts = [
        'urutan' => 'integer',
        'is_active' => 'boolean',
    ];

    public const ELEMEN_LABELS = [
        'soft_skills' => 'Internalisasi & Penerapan Soft Skills',
        'pos_k3lh_hard_skills' => 'Norma, POS (SOP), K3LH & Penerapan Hard Skills',
        'pengembangan_hard_skills' => 'Peningkatan & Pengembangan Hard Skills',
        'kewirausahaan' => 'Penyiapan Kemandirian Berwirausaha',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class);
    }

    public function nilaiTps(): HasMany
    {
        return $this->hasMany(NilaiPklTp::class, 'pkl_tp_id');
    }

    public function getElemenLabelAttribute(): string
    {
        return self::ELEMEN_LABELS[$this->elemen] ?? ucfirst(str_replace('_', ' ', (string) $this->elemen));
    }
}
