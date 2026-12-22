<?php

namespace App\Modules\Akademik\Livewire;

use App\Console\Commands\GeneratePegawaiAccountsCommand;
use App\Core\Concerns\GuardsPermission;
use App\Models\User;
use App\Modules\Akademik\Models\Rayon;
use App\Modules\Kepegawaian\Models\Pegawai;
use App\Modules\Kesiswaan\Models\Siswa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

#[Layout('components.layouts.app')]
#[Title('Pengelolaan Rayon')]
class RayonIndex extends Component
{
    use GuardsPermission;

    // Filter pencarian tabel utama
    public string $search = '';

    // Modal Form (Tambah / Edit)
    public bool $showModal = false;
    public ?int $rayonId = null;
    public string $nama = '';
    public ?string $wilayah_cakupan = null;
    public string $pembimbingMode = 'gtk'; // 'gtk' atau 'manual'
    public int|string|null $pembimbing_id = null;
    public ?string $pembimbing_nama_manual = null;
    public ?string $keterangan = null;

    // Modal Detail (Lihat)
    public bool $showDetailModal = false;
    public ?int $detailRayonId = null;
    public string $searchDetailSiswa = '';
    public ?int $filterDetailRombel = null;

    protected function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:50', Rule::unique('rayons', 'nama')->ignore($this->rayonId)],
            'wilayah_cakupan' => ['nullable', 'string', 'max:255'],
            'pembimbingMode' => ['required', Rule::in(['gtk', 'manual'])],
            'pembimbing_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->pembimbingMode !== 'gtk' || $value === null || $value === '') {
                        return;
                    }

                    if (is_string($value) && str_starts_with($value, 'pegawai:')) {
                        $pegawaiId = (int) substr($value, 8);
                        if ($pegawaiId <= 0 || ! Pegawai::where('id', $pegawaiId)->where('is_active', true)->exists()) {
                            $fail('Pegawai GTK yang dipilih tidak ditemukan atau tidak aktif.');
                        }

                        return;
                    }

                    if (! is_numeric($value) || ! User::where('id', (int) $value)->exists()) {
                        $fail('Pembimbing rayon yang dipilih tidak valid.');
                    }
                },
            ],
            'pembimbing_nama_manual' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function create(): void
    {
        $this->guard('akademik.rayon.tambah');
        $this->reset(['rayonId', 'nama', 'wilayah_cakupan', 'pembimbing_id', 'pembimbing_nama_manual', 'keterangan']);
        $this->pembimbingMode = 'gtk';
        $this->resetValidation();
        $this->showDetailModal = false;
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $this->guard('akademik.rayon.edit');
        $r = Rayon::findOrFail($id);
        $this->rayonId = $r->id;
        $this->nama = $r->nama;
        $this->wilayah_cakupan = $r->wilayah_cakupan;
        if (! $r->pembimbing_id && trim((string) ($r->pembimbing_nama_manual ?? '')) !== '') {
            $this->pembimbingMode = 'manual';
            $this->pembimbing_id = null;
            $this->pembimbing_nama_manual = $r->pembimbing_nama_manual;
        } else {
            $this->pembimbingMode = 'gtk';
            $this->pembimbing_id = $r->pembimbing_id;
            $this->pembimbing_nama_manual = null;
        }
        $this->keterangan = $r->keterangan;
        $this->resetValidation();
        $this->showDetailModal = false;
        $this->showModal = true;
    }

    public function save(): void
    {
        if ($this->rayonId) {
            $this->guard('akademik.rayon.edit');
        } else {
            $this->guard('akademik.rayon.tambah');
        }

        if ($this->pembimbing_id === '') {
            $this->pembimbing_id = null;
        }

        $this->validate();

        $data = DB::transaction(function (): array {
            if ($this->pembimbingMode === 'manual') {
                $manualName = $this->pembimbing_nama_manual !== null ? trim($this->pembimbing_nama_manual) : '';
                $resolvedPembimbingId = null;
                $resolvedManualName = $manualName !== '' ? $manualName : null;
            } else {
                $resolvedPembimbingId = $this->resolvePembimbingUserId();
                $resolvedManualName = null;
            }

            $payload = [
                'nama' => trim($this->nama),
                'wilayah_cakupan' => $this->wilayah_cakupan ? trim($this->wilayah_cakupan) : null,
                'pembimbing_id' => $resolvedPembimbingId,
                'pembimbing_nama_manual' => $resolvedManualName,
                'keterangan' => $this->keterangan ? trim($this->keterangan) : null,
            ];

            if ($this->rayonId) {
                Rayon::findOrFail($this->rayonId)->update($payload);
            } else {
                Rayon::create($payload);
            }

            $this->pembimbing_id = $resolvedPembimbingId;
            $this->pembimbing_nama_manual = $resolvedManualName;

            return $payload;
        });

        $this->showModal = false;
        session()->flash('status', "Rayon {$data['nama']} berhasil disimpan.");
    }

    /**
     * Resolve pilihan pembimbing (ID User langsung atau Pegawai GTK tanpa akun yang dibuatkan akun otomatis).
     */
    protected function resolvePembimbingUserId(): ?int
    {
        if ($this->pembimbing_id === null || $this->pembimbing_id === '') {
            return null;
        }

        if (is_string($this->pembimbing_id) && str_starts_with($this->pembimbing_id, 'pegawai:')) {
            $pegawaiId = (int) substr($this->pembimbing_id, 8);
            $pegawai = Pegawai::lockForUpdate()->findOrFail($pegawaiId);

            if (! $pegawai->user_id) {
                $email = ! empty(trim((string) $pegawai->email)) ? strtolower(trim((string) $pegawai->email)) : null;
                if ($email && User::where('email', $email)->exists()) {
                    $email = null;
                }

                $user = User::create([
                    'name' => $pegawai->nama_lengkap,
                    'username' => GeneratePegawaiAccountsCommand::generateUsername($pegawai->nama_lengkap),
                    'email' => $email,
                    'password' => Hash::make(Str::random(24)),
                    'is_active' => true,
                    'must_change_password' => true,
                ]);

                $roleName = strtolower((string) $pegawai->jenis_gtk) === 'guru' ? 'Guru' : 'Tata Usaha';
                if (Role::where('name', $roleName)->exists()) {
                    $user->assignRole($roleName);
                }

                $pegawai->update(['user_id' => $user->id]);
            }

            return (int) $pegawai->user_id;
        }

        return (int) $this->pembimbing_id;
    }

    public function showDetail(int $id): void
    {
        $this->guard('akademik.rayon.lihat');
        $this->detailRayonId = $id;
        $this->searchDetailSiswa = '';
        $this->filterDetailRombel = null;
        $this->showDetailModal = true;
    }

    public function closeDetail(): void
    {
        $this->showDetailModal = false;
        $this->detailRayonId = null;
        $this->searchDetailSiswa = '';
        $this->filterDetailRombel = null;
    }

    public function delete(int $id): void
    {
        $this->guard('akademik.rayon.hapus');
        $rayon = Rayon::withCount('siswas')->findOrFail($id);

        if ($rayon->siswas_count > 0) {
            session()->flash('error', "Rayon '{$rayon->nama}' tidak dapat dihapus karena masih memiliki {$rayon->siswas_count} siswa terdaftar. Silakan pindahkan siswa ke rayon lain terlebih dahulu.");
            return;
        }

        $nama = $rayon->nama;
        $rayon->delete();

        if ($this->detailRayonId === $id) {
            $this->closeDetail();
        }

        session()->flash('status', "Rayon '{$nama}' berhasil dihapus.");
    }

    public function getDetailRayonProperty(): ?Rayon
    {
        if (! $this->detailRayonId) {
            return null;
        }

        return Rayon::with('pembimbing.pegawai')->withCount('siswas')->find($this->detailRayonId);
    }

    public function getDetailStatsProperty(): array
    {
        if (! $this->detailRayonId) {
            return ['total' => 0, 'laki' => 0, 'perempuan' => 0, 'rombels' => []];
        }

        $allSiswas = Siswa::where('rayon_id', $this->detailRayonId)
            ->with('rombel')
            ->get(['id', 'nama', 'jk', 'rombel_id']);

        $total = $allSiswas->count();
        $laki = $allSiswas->where('jk', 'L')->count();
        $perempuan = $allSiswas->where('jk', 'P')->count();

        $rombels = $allSiswas->groupBy('rombel_id')->map(function ($group) {
            $first = $group->first();
            return [
                'id' => $first?->rombel_id,
                'nama' => $first?->rombel?->nama ?? 'Tanpa Rombel',
                'count' => $group->count(),
            ];
        })->values()->sortBy('nama')->all();

        return [
            'total' => $total,
            'laki' => $laki,
            'perempuan' => $perempuan,
            'rombels' => $rombels,
        ];
    }

    public function getDetailSiswasProperty()
    {
        if (! $this->detailRayonId) {
            return collect();
        }

        return Siswa::query()
            ->where('rayon_id', $this->detailRayonId)
            ->with('rombel')
            ->when($this->searchDetailSiswa, function ($q) {
                $term = '%' . trim($this->searchDetailSiswa) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('nama', 'like', $term)
                        ->orWhere('nisn', 'like', $term)
                        ->orWhere('nipd', 'like', $term);
                });
            })
            ->when($this->filterDetailRombel, fn ($q) => $q->where('rombel_id', $this->filterDetailRombel))
            ->orderBy('nama')
            ->get();
    }

    public function render()
    {
        $query = Rayon::with('pembimbing.pegawai')->withCount('siswas');

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('nama', 'like', $term)
                    ->orWhere('wilayah_cakupan', 'like', $term)
                    ->orWhere('pembimbing_nama_manual', 'like', $term)
                    ->orWhere('keterangan', 'like', $term)
                    ->orWhereHas('pembimbing', function ($pq) use ($term) {
                        $pq->where('name', 'like', $term)
                            ->orWhereHas('pegawai', fn ($gpq) => $gpq->where('nama_lengkap', 'like', $term)
                                ->orWhere('nip', 'like', $term)
                                ->orWhere('niy', 'like', $term));
                    });
            });
        }

        $rayons = $query->orderBy('nama')->get();

        // Seluruh pegawai aktif di data GTK dapat dipilih menjadi pembimbing rayon
        $pegawais = Pegawai::with('user')
            ->where('is_active', true)
            ->orderBy('nama_lengkap')
            ->get();

        $pembimbingOptions = $pegawais->map(function (Pegawai $pegawai): array {
            $jenisLabel = $pegawai->jenis_gtk ? ucfirst(strtolower($pegawai->jenis_gtk)) : 'GTK';
            $identitas = $pegawai->nip ?: ($pegawai->niy ?: ($pegawai->user?->username ?: 'Akun dibuat otomatis'));

            return [
                'value' => $pegawai->user_id ? (string) $pegawai->user_id : 'pegawai:' . $pegawai->id,
                'label' => "{$pegawai->nama_gelar} ({$jenisLabel} — {$identitas})",
            ];
        });

        $selectedNumericId = is_numeric($this->pembimbing_id) ? (int) $this->pembimbing_id : null;
        if ($selectedNumericId && ! $pegawais->contains('user_id', $selectedNumericId)) {
            $fallbackUser = User::with('pegawai')->find($selectedNumericId);
            if ($fallbackUser) {
                $pembimbingOptions->push([
                    'value' => (string) $fallbackUser->id,
                    'label' => ($fallbackUser->pegawai?->nama_gelar ?: $fallbackUser->name) . ' (' . ($fallbackUser->username ?? '-') . ')',
                ]);
            }
        }

        return view('akademik::livewire.rayon-index', [
            'rayons' => $rayons,
            'pembimbingOptions' => $pembimbingOptions,
            'detailRayon' => $this->detailRayon,
            'detailStats' => $this->detailStats,
            'detailSiswas' => $this->detailSiswas,
        ]);
    }
}
