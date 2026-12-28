<?php

namespace App\Modules\Rapor\Livewire\Concerns;

use App\Modules\Akademik\Models\PenugasanMengajar;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Akademik\Models\Rombel;
use App\Modules\Akademik\Support\AcademicContext;
use App\Modules\Kesiswaan\Models\Siswa;

trait InteractsWithRaporScope
{
    protected function resolveCanSelectAll(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->isSuperAdmin() || $user->can('rapor.cetak')));
    }

    protected function authUserId(): ?int
    {
        return auth()->id() ? (int) auth()->id() : null;
    }

    public function getBulkPrintableRombelsProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        if (! $activeTa) {
            return collect();
        }

        if ($this->canSelectAll) {
            return Rombel::where('tahun_ajaran_id', $activeTa->id)
                ->orderBy('tingkat')
                ->orderBy('nama')
                ->get();
        }

        $userId = $this->authUserId();
        if (! $userId) {
            return collect();
        }

        return Rombel::where('wali_kelas_id', $userId)
            ->where('tahun_ajaran_id', $activeTa->id)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();
    }

    public function getAvailableRombelsProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        if (! $activeTa) {
            return collect();
        }

        if ($this->canSelectAll) {
            return $this->bulkPrintableRombels;
        }

        $userId = $this->authUserId();
        $pegawaiId = auth()->user()?->pegawai?->id;
        $taughtRombelIds = $pegawaiId
            ? PenugasanMengajar::where('pegawai_id', $pegawaiId)->pluck('rombel_id')->unique()->values()->all()
            : [];

        if (! $userId && empty($taughtRombelIds)) {
            return collect();
        }

        return Rombel::where('tahun_ajaran_id', $activeTa->id)
            ->where(function ($q) use ($userId, $taughtRombelIds) {
                if ($userId) {
                    $q->where('wali_kelas_id', $userId);
                }
                if (! empty($taughtRombelIds)) {
                    ! $userId
                        ? $q->whereIn('id', $taughtRombelIds)
                        : $q->orWhereIn('id', $taughtRombelIds);
                }
            })
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();
    }

    public function getAvailableRayonsProperty()
    {
        if ($this->canSelectAll) {
            return Rayon::with('pembimbing.pegawai')->orderBy('nama')->get();
        }

        $userId = $this->authUserId();
        if (! $userId) {
            return collect();
        }

        return Rayon::with('pembimbing.pegawai')
            ->where('pembimbing_id', $userId)
            ->orderBy('nama')
            ->get();
    }

    public function getCanBulkPrintCurrentScopeProperty(): bool
    {
        if ($this->canSelectAll) {
            return true;
        }

        if ($this->filterScope === 'rayon') {
            return $this->selectedRayonId !== null
                && $this->availableRayons->contains('id', (int) $this->selectedRayonId);
        }

        return $this->selectedRombelId !== null
            && $this->bulkPrintableRombels->contains('id', (int) $this->selectedRombelId);
    }

    public function getSiswasProperty()
    {
        $activeTa = AcademicContext::currentTahunAjaran();
        $query = Siswa::with(['rombel.jurusan', 'rayon.pembimbing.pegawai'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'));

        if ($this->filterScope === 'rayon') {
            if (! $this->selectedRayonId) {
                return collect();
            }
            if (! $this->canSelectAll && ! $this->availableRayons->contains('id', (int) $this->selectedRayonId)) {
                return collect();
            }
            $query->where('rayon_id', $this->selectedRayonId);
            if ($activeTa) {
                $query->whereHas('rombel', fn ($rq) => $rq->where('tahun_ajaran_id', $activeTa->id));
            }
        } else {
            if (! $this->selectedRombelId) {
                return collect();
            }
            if (! $this->canSelectAll && ! $this->availableRombels->contains('id', (int) $this->selectedRombelId)) {
                return collect();
            }
            $query->inRombel((int) $this->selectedRombelId);
        }

        if (! empty(trim($this->search))) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('nama', 'like', $term)
                    ->orWhere('nisn', 'like', $term)
                    ->orWhere('nipd', 'like', $term);
            });
        }

        return $query->orderBy('nama')->get();
    }
}
