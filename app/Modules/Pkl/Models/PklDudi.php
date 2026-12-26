<?php

namespace App\Modules\Pkl\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PklDudi extends Model
{
    protected $table = 'pkl_dudis';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function penempatans(): HasMany
    {
        return $this->hasMany(PklPenempatan::class, 'pkl_dudi_id');
    }

    public function getLokasiRingkasAttribute(): string
    {
        return trim((string) ($this->kota ?: $this->alamat ?: '-'));
    }
}
