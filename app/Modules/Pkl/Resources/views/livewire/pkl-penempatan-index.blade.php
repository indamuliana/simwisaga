<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface p-6 rounded-2xl border border-border shadow-xs">
        <div>
            <div class="text-xs font-semibold text-primary uppercase tracking-wider mb-1">Kurikulum &bull; Submodul PKL</div>
            <h1 class="text-2xl font-black text-text-main tracking-tight">Penempatan Siswa PKL</h1>
            <p class="text-xs text-text-secondary mt-1">
                Setiap siswa dapat memiliki tanggal keberangkatan &amp; kepulangan berbeda. Satu Mitra DU/DI dapat menampung lebih dari satu jurusan.
            </p>
        </div>
        @if($canKelola)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('pkl.template.download', ['semester_id' => $selectedSemesterId, 'rombel_id' => $selectedRombelId]) }}"
                   class="px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-surface-hover text-xs font-bold text-text-main">
                    Unduh Template Excel
                </a>
                <button type="button" wire:click="openImportModal" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                    Impor Excel / CSV
                </button>
                <button type="button" wire:click="openBulkAssign" class="px-3.5 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                    Tempatkan Terpilih ({{ count($selectedSiswaIds) }})
                </button>
            </div>
        @endif
    </div>

    @if(session('pkl_success'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">{{ session('pkl_success') }}</div>
    @endif
    @if(session('pkl_error'))
        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs font-semibold">{{ session('pkl_error') }}</div>
    @endif

    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Semester</label>
            <select wire:model.live="selectedSemesterId" class="w-full text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                @foreach($semesters as $sem)
                    <option value="{{ $sem->id }}">Sem {{ ucfirst($sem->semester) }} ({{ $sem->tahunAjaran->nama ?? '' }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Rombel</label>
            <select wire:model.live="selectedRombelId" class="w-full text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                @foreach($rombels as $r)
                    <option value="{{ $r->id }}">{{ $r->nama }} (Tingkat {{ $r->tingkat }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Cari Siswa</label>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Nama / NISN / NIS..." class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
        </div>
    </div>

    <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                    @if($canKelola)<th class="py-3 px-3 w-10 text-center">Pilih</th>@endif
                    <th class="py-3 px-4">Siswa</th>
                    <th class="py-3 px-4">Mitra DU/DI &amp; Lokasi</th>
                    <th class="py-3 px-4">Rentang Tanggal PKL</th>
                    <th class="py-3 px-4">Instruktur / Pembimbing</th>
                    @if($canKelola)<th class="py-3 px-4 text-right w-40">Aksi</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-border text-text-main">
                @forelse($siswas as $siswa)
                    @php $list = $placements->get($siswa->id, collect()); @endphp
                    <tr class="hover:bg-surface-hover/40 align-top">
                        @if($canKelola)
                            <td class="py-3 px-3 text-center">
                                <input type="checkbox" value="{{ $siswa->id }}" wire:model.live="selectedSiswaIds" class="rounded border-border text-primary">
                            </td>
                        @endif
                        <td class="py-3 px-4">
                            <div class="font-bold">{{ $siswa->nama }}</div>
                            <div class="text-[10px] text-text-secondary font-mono">{{ $siswa->nisn }} / {{ $siswa->nipd }}</div>
                        </td>
                        <td class="py-3 px-4">
                            @forelse($list as $p)
                                <div class="mb-1.5 last:mb-0">
                                    <span class="font-semibold">{{ $p->dudi?->nama ?? '-' }}</span>
                                    <div class="text-[10px] text-text-secondary">{{ $p->lokasi_dudi }}</div>
                                </div>
                            @empty
                                <span class="text-text-muted italic">Belum ditempatkan</span>
                            @endforelse
                        </td>
                        <td class="py-3 px-4">
                            @forelse($list as $p)
                                <div class="mb-1.5 last:mb-0 text-[11px]">
                                    {{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }} &ndash; {{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                                    <span class="text-text-secondary">({{ $p->durasi_label }})</span>
                                </div>
                            @empty
                                -
                            @endforelse
                        </td>
                        <td class="py-3 px-4">
                            @forelse($list as $p)
                                <div class="mb-1.5 last:mb-0 text-[11px]">
                                    <div><span class="text-text-secondary">DUDI:</span> {{ $p->instruktur_nama ?: '-' }}</div>
                                    <div><span class="text-text-secondary">Guru:</span> {{ $p->nama_pembimbing }}</div>
                                </div>
                            @empty
                                -
                            @endforelse
                        </td>
                        @if($canKelola)
                            <td class="py-3 px-4 text-right space-y-1">
                                @foreach($list as $p)
                                    <div class="space-x-2">
                                        <button type="button" wire:click="openEditPenempatan({{ $p->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                        <button type="button" wire:click="deletePenempatan({{ $p->id }})" wire:confirm="Hapus penempatan ini?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                    </div>
                                @endforeach
                                <div>
                                    <button type="button" wire:click="openCreateForSiswa({{ $siswa->id }})" class="text-[11px] font-bold text-emerald-600 hover:underline cursor-pointer">+ Tambah DU/DI</button>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-text-secondary">Tidak ada siswa aktif pada rombel ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Modal Penempatan -->
    @if($showAssignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <form wire:submit="savePenempatan" class="w-full max-w-lg rounded-2xl bg-surface border border-border shadow-2xl p-6 space-y-3 text-xs text-text-main">
                <div class="flex items-center justify-between border-b border-border pb-3">
                    <h3 class="text-sm font-bold">{{ $isBulkAssign ? 'Penempatan Massal (' . count($selectedSiswaIds) . ' Siswa)' : ($editPenempatanId ? 'Edit Penempatan PKL' : 'Tambah Penempatan PKL') }}</h3>
                    <button type="button" wire:click="$set('showAssignModal', false)" class="text-lg font-bold text-text-muted cursor-pointer">&times;</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-semibold text-text-secondary mb-1">Mitra DU/DI</label>
                        <select wire:model="formDudiId" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            <option value="">-- Pilih DU/DI --</option>
                            @foreach($dudis as $d)
                                <option value="{{ $d->id }}">{{ $d->nama }} ({{ $d->lokasi_ringkas }})</option>
                            @endforeach
                        </select>
                        @error('formDudiId') <span class="text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Periode PKL</label>
                        <select wire:model="formPeriodeId" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            <option value="">Otomatis (Default)</option>
                            @foreach($periodes as $per)
                                <option value="{{ $per->id }}">{{ $per->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Durasi Manual (bulan, opsional)</label>
                        <input type="number" step="0.5" min="0.5" max="24" wire:model="formDurasiBulan" placeholder="Auto dari tanggal" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Tanggal Berangkat / Mulai</label>
                        <input type="date" wire:model="formTglMulai" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Tanggal Kepulangan / Selesai</label>
                        <input type="date" wire:model="formTglSelesai" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Nama Instruktur DUDI</label>
                        <input type="text" wire:model="formInstrukturNama" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Jabatan Instruktur</label>
                        <input type="text" wire:model="formInstrukturJabatan" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Guru Pembimbing (Pegawai)</label>
                        <select wire:model="formPembimbingId" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            <option value="">-- Manual / Kosong --</option>
                            @foreach($pegawais as $pg)
                                <option value="{{ $pg->id }}">{{ $pg->nama_gelar }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-text-secondary mb-1">Atau Nama Pembimbing Manual</label>
                        <input type="text" wire:model="formPembimbingManual" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-border">
                    <button type="button" wire:click="$set('showAssignModal', false)" class="px-4 py-2 rounded-xl border border-border font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Modal Impor Excel/CSV -->
    @if($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="w-full max-w-3xl max-h-[85vh] overflow-y-auto rounded-2xl bg-surface border border-border shadow-2xl p-6 space-y-4 text-xs text-text-main">
                <div class="flex items-center justify-between border-b border-border pb-3">
                    <h3 class="text-sm font-bold">Impor Penempatan, Nilai DUDI &amp; Sidang (Excel / CSV)</h3>
                    <button type="button" wire:click="$set('showImportModal', false)" class="text-lg font-bold text-text-muted cursor-pointer">&times;</button>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv" class="text-xs">
                    <button type="button" wire:click="previewExcel" class="px-3.5 py-2 rounded-xl bg-primary text-white font-bold cursor-pointer">Pratinjau</button>
                    @error('importFile') <span class="text-rose-600">{{ $message }}</span> @enderror
                </div>

                @if(!empty($importPreview))
                    <div class="flex items-center gap-3 text-xs font-bold">
                        <span class="text-emerald-600">Valid: {{ $importValidCount }}</span>
                        <span class="text-rose-600">Error: {{ $importErrorCount }}</span>
                    </div>
                    <div class="overflow-x-auto border border-border rounded-xl">
                        <table class="w-full text-left border-collapse text-[11px]">
                            <thead class="bg-surface-hover">
                                <tr>
                                    <th class="p-2">Baris</th>
                                    <th class="p-2">Siswa</th>
                                    <th class="p-2">Mitra DU/DI</th>
                                    <th class="p-2">Tanggal</th>
                                    <th class="p-2">TP 1-4</th>
                                    <th class="p-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($importPreview as $pr)
                                    <tr>
                                        <td class="p-2">{{ $pr['row_num'] }}</td>
                                        <td class="p-2 font-semibold">{{ $pr['siswa_nama'] }}</td>
                                        <td class="p-2">{{ $pr['dudi_nama'] }}</td>
                                        <td class="p-2">{{ $pr['tanggal_mulai'] ?: '-' }} &ndash; {{ $pr['tanggal_selesai'] ?: '-' }}</td>
                                        <td class="p-2 font-mono">{{ implode('/', array_map(fn($v) => $v ?? '-', $pr['tp_scores'])) }}</td>
                                        <td class="p-2">
                                            @if($pr['valid'])
                                                <span class="text-emerald-600 font-bold">OK</span>
                                            @else
                                                <span class="text-rose-600 font-bold">{{ implode(', ', $pr['errors']) }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('showImportModal', false)" class="px-4 py-2 rounded-xl border border-border font-semibold cursor-pointer">Tutup</button>
                        @if($importValidCount > 0)
                            <button type="button" wire:click="commitExcel" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
                                Simpan {{ $importValidCount }} Baris Valid
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
