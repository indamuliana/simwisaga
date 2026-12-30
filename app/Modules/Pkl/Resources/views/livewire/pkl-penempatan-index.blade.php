<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface p-6 rounded-2xl border border-border shadow-xs">
        <div>
            <div class="text-xs font-semibold text-primary uppercase tracking-wider mb-1">Kurikulum &bull; Submodul PKL</div>
            <h1 class="text-2xl font-black text-text-main tracking-tight">Penempatan Siswa PKL</h1>
            <p class="text-xs text-text-secondary mt-1">
                Seluruh siswa dikelompokkan berdasarkan Mitra DU/DI. Klik kartu jurusan untuk melihat siswa XII aktif yang belum ditempatkan.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('pkl.penempatan.export-csv', array_filter(['semester_id' => $selectedSemesterId, 'jurusan_id' => $selectedJurusanId, 'search' => trim($search) ?: null])) }}"
               class="px-3.5 py-2 rounded-xl border border-emerald-500/40 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-xs font-bold">
                Export CSV
            </a>
            @if($canKelola)
                <a href="{{ route('pkl.template.download', ['semester_id' => $selectedSemesterId]) }}"
                   class="px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-surface-hover text-xs font-bold text-text-main">
                    Unduh Template Excel
                </a>
                <button type="button" wire:click="openImportModal" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                    Impor Excel / CSV
                </button>
                <button type="button" wire:click="openAssignModal" class="px-3.5 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer">
                    + Tambah Penempatan
                </button>
            @endif
        </div>
    </div>

    @if(session('pkl_success'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">{{ session('pkl_success') }}</div>
    @endif
    @if(session('pkl_error'))
        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs font-semibold">{{ session('pkl_error') }}</div>
    @endif

    <!-- Card Siswa XII Aktif Belum Ditempatkan (1 Jurusan 1 Card) -->
    <div>
        <div class="text-[11px] font-bold uppercase tracking-wider text-text-secondary mb-2">
            Siswa XII Aktif Belum Ditempatkan (per Jurusan)
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($jurusanCards as $card)
                @php
                    $isComplete = $card['unplaced_count'] === 0;
                    $cardBorder = $isComplete
                        ? 'border-emerald-500/30 hover:border-emerald-500/60'
                        : 'border-amber-500/40 hover:border-amber-500/80';
                @endphp
                <button type="button"
                        wire:click="openUnplacedModal({{ $card['jurusan']->id }})"
                        class="text-left bg-surface rounded-2xl border {{ $cardBorder }} p-4 shadow-xs hover:shadow-sm transition-all cursor-pointer group">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-primary">{{ $card['jurusan']->kode }}</div>
                            <div class="text-xs font-bold text-text-main truncate" title="{{ $card['jurusan']->nama }}">{{ $card['jurusan']->nama }}</div>
                        </div>
                        @if($isComplete)
                            <span class="shrink-0 px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold">Lengkap</span>
                        @else
                            <span class="shrink-0 px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-bold">Belum Lengkap</span>
                        @endif
                    </div>
                    <div class="mt-3 flex items-baseline gap-1.5">
                        <span class="text-2xl font-black {{ $isComplete ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $card['unplaced_count'] }}
                        </span>
                        <span class="text-[11px] font-semibold text-text-secondary">siswa belum ditempatkan</span>
                    </div>
                    <div class="mt-2 pt-2 border-t border-border flex items-center justify-between text-[10px] text-text-secondary">
                        <span>Sudah: <strong class="text-text-main">{{ $card['placed_count'] }}</strong> / {{ $card['total_xii'] }} XII</span>
                        <span class="font-semibold text-primary group-hover:underline">Lihat daftar &rarr;</span>
                    </div>
                </button>
            @endforeach
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Semester</label>
                <select wire:model.live="selectedSemesterId" class="w-full text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                    @foreach($semesters as $sem)
                        <option value="{{ $sem->id }}">Sem {{ ucfirst($sem->semester) }} ({{ $sem->tahunAjaran->nama ?? '' }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Filter Jurusan</label>
                <select wire:model.live="selectedJurusanId" class="w-full text-xs font-semibold rounded-xl border-border bg-surface text-text-main">
                    <option value="">Semua Jurusan</option>
                    @foreach($jurusans as $j)
                        <option value="{{ $j->id }}">{{ $j->kode }} — {{ $j->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-text-secondary mb-1">Cari Siswa / Industri / Pembimbing</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Nama siswa, NISN, DU/DI, kota, instruktur..." class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
            </div>
        </div>
        <div class="text-xs text-text-secondary">
            Menampilkan <strong class="text-text-main">{{ $filteredPlacements->count() }}</strong> penempatan pada <strong class="text-text-main">{{ $groupedByDudi->count() }}</strong> Mitra DU/DI.
        </div>
    </div>

    <!-- Satu Tabel Panjang Dikelompokkan per Industri -->
    <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                    <th class="py-3 px-3 w-12 text-center">No</th>
                    <th class="py-3 px-4">Siswa</th>
                    <th class="py-3 px-4">Rombel / Jurusan</th>
                    <th class="py-3 px-4">Rentang Tanggal PKL</th>
                    <th class="py-3 px-4">Instruktur / Pembimbing</th>
                    @if($canKelola)<th class="py-3 px-4 text-right w-32">Aksi</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-border text-text-main">
                @forelse($groupedByDudi as $dudiId => $items)
                    @php
                        $dudi = $items->first()?->dudi;
                        $jurBadges = $items->map(fn ($it) => $it->siswa?->rombel?->jurusan?->kode)->filter()->unique()->values();
                    @endphp
                    <tr class="bg-surface-hover/90 border-t-2 border-border">
                        <td colspan="{{ $canKelola ? 6 : 5 }}" class="py-2.5 px-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="font-black text-text-main text-xs">{{ $dudi?->nama ?? 'DU/DI Tidak Diketahui' }}</span>
                                    @if($dudi?->lokasi_ringkas && $dudi->lokasi_ringkas !== '-')
                                        <span class="text-[11px] text-text-secondary">&bull; {{ $dudi->lokasi_ringkas }}</span>
                                    @endif
                                    <span class="px-2 py-0.5 rounded-full bg-primary/10 text-primary text-[10px] font-bold">
                                        {{ $items->count() }} siswa
                                    </span>
                                    @foreach($jurBadges as $jk)
                                        <span class="px-1.5 py-0.5 rounded-md bg-surface border border-border text-text-secondary text-[10px] font-semibold">
                                            {{ $jk }}
                                        </span>
                                    @endforeach
                                </div>
                                @if($canKelola && $dudi)
                                    <button type="button"
                                            wire:click="openAssignForDudi({{ $dudiId }})"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer shrink-0">
                                        + Tambah Siswa
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @foreach($items as $idx => $p)
                        <tr class="hover:bg-surface-hover/40 align-top">
                            <td class="py-2.5 px-3 text-center font-mono text-text-secondary">{{ $idx + 1 }}</td>
                            <td class="py-2.5 px-4">
                                <div class="font-bold">{{ $p->siswa?->nama ?? '-' }}</div>
                                <div class="text-[10px] text-text-secondary font-mono">{{ $p->siswa?->nisn ?? '-' }} / {{ $p->siswa?->nipd ?? '-' }}</div>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-semibold text-[11px]">{{ $p->siswa?->rombel?->nama ?? '-' }}</div>
                                <div class="text-[10px] text-text-secondary">{{ $p->siswa?->rombel?->jurusan?->kode ?? '-' }}</div>
                            </td>
                            <td class="py-2.5 px-4 text-[11px]">
                                {{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }} &ndash; {{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                                <div class="text-[10px] text-text-secondary">{{ $p->durasi_label }}</div>
                            </td>
                            <td class="py-2.5 px-4 text-[11px]">
                                <div><span class="text-text-secondary">DUDI:</span> {{ $p->instruktur_nama ?: '-' }}</div>
                                <div><span class="text-text-secondary">Guru:</span> {{ $p->nama_pembimbing }}</div>
                            </td>
                            @if($canKelola)
                                <td class="py-2.5 px-4 text-right whitespace-nowrap space-x-2">
                                    <button type="button" wire:click="openEditPenempatan({{ $p->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                    <button type="button" wire:click="deletePenempatan({{ $p->id }})" wire:confirm="Hapus penempatan {{ $p->siswa?->nama }}?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="{{ $canKelola ? 6 : 5 }}" class="py-12 text-center text-text-secondary">
                            Belum ada data penempatan PKL yang cocok dengan filter ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Modal Daftar Siswa XII Belum Ditempatkan per Jurusan -->
    @if($showUnplacedModal && $activeUnplacedCard)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="w-full max-w-2xl max-h-[85vh] flex flex-col rounded-2xl bg-surface border border-border shadow-2xl overflow-hidden text-xs text-text-main">
                <div class="px-6 py-4 border-b border-border bg-surface-hover/50 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold">
                            Siswa XII Belum Ditempatkan &mdash; {{ $activeUnplacedCard['jurusan']->kode }}
                        </h3>
                        <p class="text-[11px] text-text-secondary mt-0.5">
                            {{ $activeUnplacedCard['jurusan']->nama }} ({{ $activeUnplacedCard['unplaced_count'] }} dari {{ $activeUnplacedCard['total_xii'] }} siswa aktif belum ditempatkan)
                        </p>
                    </div>
                    <button type="button" wire:click="closeUnplacedModal" class="text-lg font-bold text-text-muted hover:text-text-main cursor-pointer">&times;</button>
                </div>

                <div class="p-5 overflow-y-auto flex-1 space-y-3">
                    @if($activeUnplacedCard['unplaced_students']->isEmpty())
                        <div class="py-8 text-center text-emerald-600 dark:text-emerald-400 font-bold">
                            Seluruh siswa XII aktif jurusan {{ $activeUnplacedCard['jurusan']->kode }} sudah ditempatkan di DU/DI.
                        </div>
                    @else
                        @if($canKelola)
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[11px] text-text-secondary">
                                    Terpilih: <strong class="text-text-main">{{ count($unplacedSelectedIds) }}</strong> siswa
                                </span>
                                <div class="flex gap-1.5">
                                    <button type="button" wire:click="selectAllUnplacedInModal" class="px-2.5 py-1 rounded-lg border border-border bg-surface-hover hover:bg-primary/10 hover:text-primary text-[11px] font-semibold cursor-pointer">
                                        Pilih Semua
                                    </button>
                                    <button type="button" wire:click="clearUnplacedSelection" class="px-2.5 py-1 rounded-lg border border-border bg-surface-hover text-[11px] font-semibold cursor-pointer">
                                        Kosongkan
                                    </button>
                                </div>
                            </div>
                        @endif

                        <div class="border border-border rounded-xl overflow-hidden">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-surface-hover/70 border-b border-border text-[10px] font-bold uppercase text-text-secondary">
                                    <tr>
                                        @if($canKelola)<th class="py-2 px-3 w-10 text-center">Pilih</th>@endif
                                        <th class="py-2 px-3">Nama Siswa</th>
                                        <th class="py-2 px-3">Rombel</th>
                                        <th class="py-2 px-3">Rayon</th>
                                        @if($canKelola)<th class="py-2 px-3 text-right w-28">Aksi</th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    @foreach($activeUnplacedCard['unplaced_students'] as $us)
                                        <tr class="hover:bg-surface-hover/40">
                                            @if($canKelola)
                                                <td class="py-2 px-3 text-center">
                                                    <input type="checkbox" value="{{ $us->id }}" wire:model.live="unplacedSelectedIds" class="rounded border-border text-primary">
                                                </td>
                                            @endif
                                            <td class="py-2 px-3">
                                                <div class="font-bold">{{ $us->nama }}</div>
                                                <div class="text-[10px] text-text-secondary font-mono">{{ $us->nisn ?? '-' }} / {{ $us->nipd ?? '-' }}</div>
                                            </td>
                                            <td class="py-2 px-3">{{ $us->rombel?->nama ?? '-' }}</td>
                                            <td class="py-2 px-3 text-text-secondary">{{ $us->rayon?->nama ?? '-' }}</td>
                                            @if($canKelola)
                                                <td class="py-2 px-3 text-right">
                                                    <button type="button" wire:click="openAssignFromUnplaced({{ $us->id }})" class="text-emerald-600 font-bold hover:underline cursor-pointer">
                                                        + Tempatkan
                                                    </button>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="px-6 py-3.5 border-t border-border bg-surface-hover/40 flex items-center justify-between gap-2">
                    <button type="button" wire:click="closeUnplacedModal" class="px-4 py-2 rounded-xl border border-border bg-surface font-semibold cursor-pointer">
                        Tutup
                    </button>
                    @if($canKelola && count($unplacedSelectedIds) > 0)
                        <button type="button" wire:click="openAssignFromUnplaced" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">
                            Tempatkan Terpilih ({{ count($unplacedSelectedIds) }}) ke DU/DI
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <!-- Modal Penempatan Terpadu (Tambah / Edit + Multi-Siswa + DU/DI Baru) -->
    @if($showAssignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <form wire:submit="savePenempatan" class="w-full max-w-2xl max-h-[90vh] flex flex-col rounded-2xl bg-surface border border-border shadow-2xl overflow-hidden text-xs text-text-main">
                <div class="px-6 py-4 border-b border-border bg-surface-hover/50 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold">
                            {{ $editPenempatanId ? 'Edit Penempatan PKL' : 'Tambah Penempatan Siswa PKL' }}
                        </h3>
                        @if($editPenempatanId && $editStudentName)
                            <p class="text-[11px] text-text-secondary mt-0.5">{{ $editStudentName }}</p>
                        @elseif(!$editPenempatanId)
                            <p class="text-[11px] text-text-secondary mt-0.5">Pilih Mitra DU/DI (otomatis mengisi tanggal &amp; pembimbing dari penempatan sebelumnya bila ada) lalu centang siswa.</p>
                        @endif
                    </div>
                    <button type="button" wire:click="$set('showAssignModal', false)" class="text-lg font-bold text-text-muted hover:text-text-main cursor-pointer">&times;</button>
                </div>

                <div class="p-6 overflow-y-auto flex-1 space-y-4">
                    <!-- Bagian Mitra DU/DI -->
                    <div class="p-3.5 rounded-xl border border-border bg-surface-hover/25 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label class="font-bold text-text-main">Mitra DU/DI</label>
                            <button type="button" wire:click="toggleCreateNewDudi" class="text-[11px] font-bold text-primary hover:underline cursor-pointer">
                                {{ $creatingNewDudi ? '← Pilih dari daftar DU/DI' : '+ Buat DU/DI Baru' }}
                            </button>
                        </div>

                        @if($creatingNewDudi)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div class="sm:col-span-2">
                                    <input type="text" wire:model="newDudiNama" placeholder="Nama perusahaan / instansi DU/DI *" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                    @error('newDudiNama') <span class="text-rose-600">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <input type="text" wire:model="newDudiKota" placeholder="Kota / Kabupaten" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                </div>
                                <div>
                                    <input type="text" wire:model="newDudiAlamat" placeholder="Alamat lengkap (opsional)" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                </div>
                            </div>
                        @else
                            <select wire:model.live="formDudiId" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                <option value="">-- Pilih DU/DI --</option>
                                @foreach($dudis as $d)
                                    @php
                                        $jurLabel = $d->jurusans->pluck('kode')->implode(', ');
                                        $mouLabel = $d->mou_status_meta['label'] ?? 'Belum MoU';
                                    @endphp
                                    <option value="{{ $d->id }}">{{ $d->nama }} ({{ $d->lokasi_ringkas }}){{ $jurLabel !== '' ? " [{$jurLabel}]" : '' }} &bull; MoU: {{ $mouLabel }}</option>
                                @endforeach
                            </select>
                            @error('formDudiId') <span class="text-rose-600">{{ $message }}</span> @enderror
                        @endif
                    </div>

                    <!-- Bagian Multi-Pilih Siswa (Khusus Mode Tambah) -->
                    @if(!$editPenempatanId)
                        <div class="p-3.5 rounded-xl border border-border bg-surface-hover/25 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="font-bold text-text-main">
                                    Pilih Siswa XII ({{ count($formSiswaIds) }} terpilih)
                                </label>
                                <div class="flex gap-1.5">
                                    <button type="button"
                                            wire:click="selectAllVisibleModalStudents({{ json_encode($modalCandidateStudents->pluck('id')->all()) }})"
                                            class="px-2 py-0.5 rounded-md border border-border bg-surface hover:bg-primary/10 hover:text-primary text-[10px] font-semibold cursor-pointer">
                                        Pilih Semua Tampil
                                    </button>
                                    <button type="button"
                                            wire:click="clearModalStudentSelection"
                                            class="px-2 py-0.5 rounded-md border border-border bg-surface text-[10px] font-semibold cursor-pointer">
                                        Kosongkan
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <input type="text" wire:model.live.debounce.250ms="assignStudentSearch" placeholder="Cari nama / NISN / rombel..." class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                <select wire:model.live="assignJurusanFilter" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                    <option value="">Semua Jurusan</option>
                                    @foreach($jurusans as $j)
                                        <option value="{{ $j->id }}">{{ $j->kode }} — {{ $j->nama }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <label class="inline-flex items-center gap-1.5 text-[11px] text-text-secondary cursor-pointer select-none">
                                <input type="checkbox" wire:model.live="showAlreadyPlacedInModal" class="rounded border-border text-primary">
                                <span>Tampilkan juga siswa yang sudah ditempatkan di DU/DI lain</span>
                            </label>

                            <div class="max-h-44 overflow-y-auto rounded-xl border border-border bg-surface divide-y divide-border">
                                @forelse($modalCandidateStudents as $cs)
                                    <label class="flex items-center justify-between gap-2 px-3 py-2 hover:bg-surface-hover/50 cursor-pointer select-none">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <input type="checkbox" value="{{ $cs->id }}" wire:model.live="formSiswaIds" class="rounded border-border text-primary">
                                            <span class="min-w-0">
                                                <span class="font-semibold text-text-main block truncate">{{ $cs->nama }}</span>
                                                <span class="text-[10px] text-text-secondary">{{ $cs->rombel?->nama ?? '-' }} &bull; {{ $cs->rombel?->jurusan?->kode ?? '-' }}</span>
                                            </span>
                                        </span>
                                        @if($placedSiswaIds->has($cs->id))
                                            <span class="shrink-0 px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-semibold">Sudah di DU/DI</span>
                                        @endif
                                    </label>
                                @empty
                                    <div class="p-4 text-center text-text-secondary text-[11px]">Tidak ada siswa XII yang sesuai filter.</div>
                                @endforelse
                            </div>
                            @error('formSiswaIds') <span class="text-rose-600">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    <!-- Detail Tanggal & Pembimbing -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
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
                            @error('formTglSelesai') <span class="text-rose-600">{{ $message }}</span> @enderror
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
                </div>

                <div class="px-6 py-3.5 border-t border-border bg-surface-hover/40 flex justify-end gap-2">
                    <button type="button" wire:click="$set('showAssignModal', false)" class="px-4 py-2 rounded-xl border border-border bg-surface font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">
                        {{ $editPenempatanId ? 'Simpan Perubahan' : 'Simpan Penempatan (' . count($formSiswaIds) . ' Siswa)' }}
                    </button>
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
