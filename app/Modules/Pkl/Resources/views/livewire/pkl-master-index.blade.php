<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface p-6 rounded-2xl border border-border shadow-xs">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-primary uppercase tracking-wider mb-1">
                <span>Kurikulum &bull; Submodul PKL</span>
            </div>
            <h1 class="text-2xl font-black text-text-main tracking-tight">Master Periode, DU/DI &amp; TP PKL</h1>
            <p class="text-xs text-text-secondary mt-1">
                Atur periode PKL &amp; bobot DUDI/Sidang, daftar mitra DU/DI (multi-jurusan), serta 4 TP CP PKL Kemendikdasmen per jurusan.
            </p>
        </div>
        <div class="w-full md:w-64">
            <label class="block text-[10px] font-bold uppercase tracking-wider text-text-secondary mb-1">Semester</label>
            <select wire:model.live="selectedSemesterId" class="w-full text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                @foreach($semesters as $sem)
                    <option value="{{ $sem->id }}">Sem {{ ucfirst($sem->semester) }} ({{ $sem->tahunAjaran->nama ?? '' }})</option>
                @endforeach
            </select>
        </div>
    </div>

    @if(session('pkl_success'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">
            {{ session('pkl_success') }}
        </div>
    @endif
    @if(session('pkl_error'))
        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs font-semibold">
            {{ session('pkl_error') }}
        </div>
    @endif

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 bg-surface p-2 rounded-2xl border border-border shadow-xs">
        @foreach(['periode' => 'Periode & Bobot PKL', 'dudi' => 'Mitra DU/DI', 'tp' => 'Bank 4 TP per Jurusan'] as $tabKey => $tabLabel)
            <button type="button"
                    wire:click="$set('activeTab', '{{ $tabKey }}')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer {{ $activeTab === $tabKey ? 'bg-primary text-white shadow-xs' : 'text-text-secondary hover:bg-surface-hover hover:text-text-main' }}">
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    @if($activeTab === 'periode')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            @if($canKelola)
                <form wire:submit="savePeriode" class="lg:col-span-4 bg-surface p-5 rounded-2xl border border-border shadow-xs space-y-3">
                    <h2 class="text-sm font-bold text-text-main">{{ $editPeriodeId ? 'Edit Periode PKL' : 'Tambah Periode PKL' }}</h2>
                    <div>
                        <label class="block text-[11px] font-semibold text-text-secondary mb-1">Nama Periode</label>
                        <input type="text" wire:model="periodeNama" placeholder="PKL Gelombang 1 2026/2027" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        @error('periodeNama') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Tgl Mulai Default</label>
                            <input type="date" wire:model="periodeMulai" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Tgl Selesai Default</label>
                            <input type="date" wire:model="periodeSelesai" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Bobot DUDI (%)</label>
                            <input type="number" min="0" max="100" wire:model="bobotDudi" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Bobot Sidang (%)</label>
                            <input type="number" min="0" max="100" wire:model="bobotSidang" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">KKM</label>
                            <input type="number" step="0.5" min="0" max="100" wire:model="periodeKkm" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                    </div>
                    @error('bobotDudi') <span class="block text-[11px] text-rose-600">{{ $message }}</span> @enderror
                    <label class="flex items-center gap-2 text-xs text-text-main">
                        <input type="checkbox" wire:model="periodeActive" class="rounded border-border text-primary">
                        <span>Periode Aktif</span>
                    </label>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                            {{ $editPeriodeId ? 'Update' : 'Simpan' }}
                        </button>
                        @if($editPeriodeId)
                            <button type="button" wire:click="resetPeriodeForm" class="px-4 py-2 rounded-xl border border-border text-xs font-semibold text-text-main cursor-pointer">Batal</button>
                        @endif
                    </div>
                </form>
            @endif

            <div class="{{ $canKelola ? 'lg:col-span-8' : 'lg:col-span-12' }} bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                            <th class="py-3 px-4">Nama Periode</th>
                            <th class="py-3 px-4">Rentang Default</th>
                            <th class="py-3 px-4 text-center">Bobot</th>
                            <th class="py-3 px-4 text-center">KKM</th>
                            <th class="py-3 px-4 text-center">Siswa</th>
                            @if($canKelola)<th class="py-3 px-4 text-right">Aksi</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border text-text-main">
                        @forelse($periodes as $per)
                            <tr class="hover:bg-surface-hover/40">
                                <td class="py-3 px-4 font-bold">
                                    {{ $per->nama }}
                                    @if($per->is_active)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[10px]">Aktif</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-text-secondary">
                                    {{ $per->tanggal_mulai_default?->format('d/m/Y') ?? '-' }} &ndash; {{ $per->tanggal_selesai_default?->format('d/m/Y') ?? '-' }}
                                </td>
                                <td class="py-3 px-4 text-center font-mono">{{ $per->bobot_dudi }}% / {{ $per->bobot_sidang }}%</td>
                                <td class="py-3 px-4 text-center font-mono">{{ number_format($per->kkm, 0) }}</td>
                                <td class="py-3 px-4 text-center">{{ $per->penempatans_count }}</td>
                                @if($canKelola)
                                    <td class="py-3 px-4 text-right space-x-2">
                                        <button type="button" wire:click="editPeriode({{ $per->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                        <button type="button" wire:click="deletePeriode({{ $per->id }})" wire:confirm="Hapus periode ini?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-text-secondary">Belum ada periode PKL pada semester ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif($activeTab === 'dudi')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            @if($canKelola)
                <form wire:submit="saveDudi" class="lg:col-span-4 bg-surface p-5 rounded-2xl border border-border shadow-xs space-y-3">
                    <h2 class="text-sm font-bold text-text-main">{{ $editDudiId ? 'Edit Mitra DU/DI' : 'Tambah Mitra DU/DI' }}</h2>
                    <div>
                        <label class="block text-[11px] font-semibold text-text-secondary mb-1">Nama Perusahaan / Instansi</label>
                        <input type="text" wire:model="dudiNama" placeholder="PT Teknologi Digital Nusantara" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        @error('dudiNama') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Bidang Usaha</label>
                            <input type="text" wire:model="dudiBidang" placeholder="Teknologi / Hotel / Ritel" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Kota / Kab.</label>
                            <input type="text" wire:model="dudiKota" placeholder="Garut / Bandung" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-text-secondary mb-1">Alamat Lengkap</label>
                        <textarea wire:model="dudiAlamat" rows="2" class="w-full text-xs rounded-xl border-border bg-surface text-text-main"></textarea>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Pimpinan</label>
                            <input type="text" wire:model="dudiPimpinan" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">No. Telepon</label>
                            <input type="text" wire:model="dudiKontakTelp" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                    </div>
                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                            {{ $editDudiId ? 'Update' : 'Simpan' }}
                        </button>
                        @if($editDudiId)
                            <button type="button" wire:click="resetDudiForm" class="px-4 py-2 rounded-xl border border-border text-xs font-semibold text-text-main cursor-pointer">Batal</button>
                        @endif
                    </div>
                </form>
            @endif

            <div class="{{ $canKelola ? 'lg:col-span-8' : 'lg:col-span-12' }} bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                <div class="p-4 border-b border-border">
                    <input type="text" wire:model.live.debounce.300ms="searchDudi" placeholder="Cari nama DU/DI, kota, atau bidang usaha..." class="w-full sm:w-80 text-xs rounded-xl border-border bg-surface text-text-main">
                </div>
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                            <th class="py-3 px-4">Mitra DU/DI</th>
                            <th class="py-3 px-4">Lokasi</th>
                            <th class="py-3 px-4">Jurusan Ditampung</th>
                            <th class="py-3 px-4 text-center">Siswa</th>
                            @if($canKelola)<th class="py-3 px-4 text-right">Aksi</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border text-text-main">
                        @forelse($dudis as $d)
                            @php
                                $jurList = $d->penempatans->map(fn($p) => $p->siswa?->rombel?->jurusan?->kode)->filter()->unique()->values();
                            @endphp
                            <tr class="hover:bg-surface-hover/40">
                                <td class="py-3 px-4">
                                    <div class="font-bold">{{ $d->nama }}</div>
                                    <div class="text-[10px] text-text-secondary">{{ $d->bidang_usaha ?: '-' }}</div>
                                </td>
                                <td class="py-3 px-4 text-text-secondary">{{ $d->lokasi_ringkas }}</td>
                                <td class="py-3 px-4">
                                    @forelse($jurList as $jk)
                                        <span class="inline-block mr-1 px-1.5 py-0.5 rounded bg-primary/10 text-primary text-[10px] font-bold">{{ $jk }}</span>
                                    @empty
                                        <span class="text-text-muted text-[11px]">Lintas jurusan</span>
                                    @endforelse
                                </td>
                                <td class="py-3 px-4 text-center font-mono">{{ $d->penempatans_count }}</td>
                                @if($canKelola)
                                    <td class="py-3 px-4 text-right space-x-2">
                                        <button type="button" wire:click="editDudi({{ $d->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                        <button type="button" wire:click="deleteDudi({{ $d->id }})" wire:confirm="Hapus Mitra DU/DI ini?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-text-secondary">Belum ada Mitra DU/DI terdaftar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <label class="text-xs font-bold text-text-secondary">Jurusan:</label>
                <select wire:model.live="selectedJurusanId" class="text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                    @foreach($jurusans as $j)
                        <option value="{{ $j->id }}">{{ $j->kode }} — {{ $j->nama }}</option>
                    @endforeach
                </select>
            </div>
            @if($canKelola)
                <div class="flex gap-2">
                    <button type="button" wire:click="seedDefaultTps(false)" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                        Isi 4 TP Standar (Jurusan Ini)
                    </button>
                    <button type="button" wire:click="seedDefaultTps(true)" class="px-3.5 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                        Isi Semua Jurusan
                    </button>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            @if($canKelola)
                <form wire:submit="saveTp" class="lg:col-span-4 bg-surface p-5 rounded-2xl border border-border shadow-xs space-y-3">
                    <h2 class="text-sm font-bold text-text-main">{{ $editTpId ? 'Edit TP PKL' : 'Tambah TP PKL' }}</h2>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Kode</label>
                            <input type="text" wire:model="tpKode" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-text-secondary mb-1">Urutan</label>
                            <input type="number" min="1" max="20" wire:model="tpUrutan" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-text-secondary mb-1">Elemen CP PKL Kemendikdasmen</label>
                        <select wire:model="tpElemen" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                            @foreach($elemenLabels as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-text-secondary mb-1">Deskripsi Tujuan Pembelajaran</label>
                        <textarea wire:model="tpDeskripsi" rows="4" class="w-full text-xs rounded-xl border-border bg-surface text-text-main"></textarea>
                        @error('tpDeskripsi') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                            {{ $editTpId ? 'Update' : 'Simpan' }}
                        </button>
                        @if($editTpId)
                            <button type="button" wire:click="resetTpForm" class="px-4 py-2 rounded-xl border border-border text-xs font-semibold text-text-main cursor-pointer">Batal</button>
                        @endif
                    </div>
                </form>
            @endif

            <div class="{{ $canKelola ? 'lg:col-span-8' : 'lg:col-span-12' }} bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                            <th class="py-3 px-4 w-16">Kode</th>
                            <th class="py-3 px-4 w-48">Elemen CP</th>
                            <th class="py-3 px-4">Deskripsi TP</th>
                            @if($canKelola)<th class="py-3 px-4 text-right w-28">Aksi</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border text-text-main">
                        @forelse($tps as $tp)
                            <tr class="hover:bg-surface-hover/40">
                                <td class="py-3 px-4 font-bold">{{ $tp->kode }}</td>
                                <td class="py-3 px-4 text-[11px] text-text-secondary">{{ $tp->elemen_label }}</td>
                                <td class="py-3 px-4">{{ $tp->deskripsi }}</td>
                                @if($canKelola)
                                    <td class="py-3 px-4 text-right space-x-2">
                                        <button type="button" wire:click="editTp({{ $tp->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                        <button type="button" wire:click="deleteTp({{ $tp->id }})" wire:confirm="Hapus TP ini?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-10 text-center text-text-secondary">Belum ada TP untuk jurusan ini. Klik "Isi 4 TP Standar".</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
