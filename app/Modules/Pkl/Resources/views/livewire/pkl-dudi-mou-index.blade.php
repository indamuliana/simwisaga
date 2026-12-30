<div class="space-y-6">
    <!-- Header Halaman -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-surface p-6 rounded-2xl border border-border shadow-xs">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-primary uppercase tracking-wider mb-1">
                <span>Kurikulum &bull; Submodul PKL</span>
            </div>
            <h1 class="text-2xl font-black text-text-main tracking-tight">Data DUDI / MoU (Mitra Industri)</h1>
            <p class="text-xs text-text-secondary mt-1">
                Kelola profil mitra industri, ruang lingkup kerja sama, kompetensi keahlian, kontak PIC, serta masa berlaku MoU.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('pkl.dudi-mou.export-excel', array_filter([
                'search' => trim($search) ?: null,
                'jurusan_id' => $filterJurusanId ?: null,
                'ruang_lingkup' => $filterRuangLingkup ?: null,
                'mou_status' => $filterMouStatus ?: null,
            ])) }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-surface-hover text-text-main text-xs font-bold transition-all">
                <span>Ekspor Excel</span>
            </a>

            @if($canKelola)
                <a href="{{ route('pkl.dudi-mou.template-excel') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-surface-hover text-text-main text-xs font-bold transition-all">
                    <span>Unduh Template</span>
                </a>
                <button type="button"
                        wire:click="openImportModal"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all cursor-pointer">
                    <span>Impor Excel</span>
                </button>
                <button type="button"
                        wire:click="openCreateModal"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold transition-all cursor-pointer shadow-xs">
                    <span>+ Tambah DUDI / MoU</span>
                </button>
            @endif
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

    <!-- Kartu Ringkasan Statistik (Quick Filter Status MoU) -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <button type="button"
                wire:click="resetFilters"
                class="text-left p-4 rounded-2xl border transition-all cursor-pointer {{ $filterMouStatus === '' ? 'border-primary bg-primary/5' : 'border-border bg-surface hover:bg-surface-hover/50' }}">
            <div class="text-[10px] font-bold uppercase tracking-wider text-text-secondary">Total DUDI / Mitra</div>
            <div class="text-2xl font-black text-text-main mt-1">{{ $stats['total'] }}</div>
        </button>

        <button type="button"
                wire:click="setMouStatusFilter('mou_aktif_all')"
                class="text-left p-4 rounded-2xl border transition-all cursor-pointer {{ $filterMouStatus === 'mou_aktif_all' ? 'border-emerald-500 bg-emerald-500/10' : 'border-border bg-surface hover:bg-surface-hover/50' }}">
            <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">MoU Aktif</div>
            <div class="text-2xl font-black text-emerald-700 dark:text-emerald-300 mt-1">{{ $stats['aktif'] }}</div>
        </button>

        <button type="button"
                wire:click="setMouStatusFilter('akan_habis')"
                class="text-left p-4 rounded-2xl border transition-all cursor-pointer {{ $filterMouStatus === 'akan_habis' ? 'border-amber-500 bg-amber-500/10' : 'border-border bg-surface hover:bg-surface-hover/50' }}">
            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">Akan Habis ({{ $currentYear }})</div>
            <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mt-1">{{ $stats['akan_habis'] }}</div>
        </button>

        <button type="button"
                wire:click="setMouStatusFilter('kadaluarsa')"
                class="text-left p-4 rounded-2xl border transition-all cursor-pointer {{ $filterMouStatus === 'kadaluarsa' ? 'border-rose-500 bg-rose-500/10' : 'border-border bg-surface hover:bg-surface-hover/50' }}">
            <div class="text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400">Kadaluarsa</div>
            <div class="text-2xl font-black text-rose-700 dark:text-rose-300 mt-1">{{ $stats['kadaluarsa'] }}</div>
        </button>

        <button type="button"
                wire:click="setMouStatusFilter('belum_mou')"
                class="text-left p-4 rounded-2xl border transition-all cursor-pointer col-span-2 md:col-span-1 {{ $filterMouStatus === 'belum_mou' ? 'border-slate-500 bg-slate-500/10' : 'border-border bg-surface hover:bg-surface-hover/50' }}">
            <div class="text-[10px] font-bold uppercase tracking-wider text-text-secondary">Belum MoU</div>
            <div class="text-2xl font-black text-text-main mt-1">{{ $stats['belum_mou'] }}</div>
        </button>
    </div>

    <!-- Baris Filter & Tabel Data -->
    <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
        <div class="p-4 border-b border-border grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-4">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-text-secondary mb-1">Cari DUDI / PIC / Alamat</label>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Ketik nama perusahaan, alamat, nama/kontak PIC..."
                       class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
            </div>
            <div class="md:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-text-secondary mb-1">Kompetensi Keahlian</label>
                <select wire:model.live="filterJurusanId" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                    <option value="">Semua Jurusan</option>
                    @foreach($jurusans as $j)
                        <option value="{{ $j->id }}">{{ $j->kode }} — {{ $j->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-text-secondary mb-1">Ruang Lingkup</label>
                <select wire:model.live="filterRuangLingkup" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                    <option value="">Semua Ruang Lingkup</option>
                    @foreach($ruangLingkupOptions as $scopeKey => $scopeLabel)
                        <option value="{{ $scopeKey }}">{{ $ruangLingkupShortLabels[$scopeKey] ?? $scopeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-text-secondary mb-1">Status MoU</label>
                <select wire:model.live="filterMouStatus" class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
                    <option value="">Semua Status</option>
                    <option value="mou_aktif_all">Semua Aktif (Berbatas + Tanpa Batas)</option>
                    @foreach($mouStatusLabels as $mKey => $mLabel)
                        <option value="{{ $mKey }}">{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-1 flex justify-end">
                @if($hasActiveFilter)
                    <button type="button"
                            wire:click="resetFilters"
                            class="w-full md:w-auto px-3 py-2 rounded-xl border border-border hover:bg-surface-hover text-xs font-semibold text-text-secondary hover:text-text-main cursor-pointer">
                        Reset
                    </button>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold tracking-wide">
                        <th class="py-3 px-3 text-center w-10">No</th>
                        <th class="py-3 px-3 min-w-[200px]">Nama Perusahaan</th>
                        <th class="py-3 px-3 min-w-[210px]">Ruang Lingkup</th>
                        <th class="py-3 px-3 min-w-[130px]">Kompetensi Keahlian</th>
                        <th class="py-3 px-3 min-w-[220px]">Alamat Perusahaan</th>
                        <th class="py-3 px-3 min-w-[130px]">Nama PIC</th>
                        <th class="py-3 px-3 min-w-[120px]">Jabatan PIC</th>
                        <th class="py-3 px-3 min-w-[130px]">Kontak PIC</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">Tahun Pertama MoU</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">Tanggal MoU</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">Tahun Habis MoU</th>
                        @if($canKelola)
                            <th class="py-3 px-3 text-right whitespace-nowrap">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-border text-text-main">
                    @forelse($dudis as $idx => $d)
                        @php
                            $meta = $d->mou_status_meta;
                            $scopeKeys = is_array($d->ruang_lingkup) ? $d->ruang_lingkup : [];
                        @endphp
                        <tr class="hover:bg-surface-hover/40 align-top">
                            <td class="py-3 px-3 text-center font-mono text-text-secondary">
                                {{ $dudis->firstItem() + $idx }}
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-bold text-text-main">{{ $d->nama }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span class="inline-block px-1.5 py-0.5 rounded border text-[10px] font-bold {{ $meta['badge_class'] }}">
                                        {{ $meta['label'] }}
                                    </span>
                                    @if($d->kota)
                                        <span class="text-[10px] text-text-secondary">{{ $d->kota }}</span>
                                    @endif
                                    @if($d->penempatans_count > 0)
                                        <span class="text-[10px] text-primary font-semibold">&bull; {{ $d->penempatans_count }} siswa PKL</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                @if(!empty($scopeKeys))
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($scopeKeys as $sk)
                                            @if(isset($ruangLingkupOptions[$sk]))
                                                <span title="{{ $ruangLingkupOptions[$sk] }}"
                                                      class="inline-block px-1.5 py-0.5 rounded bg-surface-hover border border-border text-text-main text-[10px] font-medium">
                                                    {{ $ruangLingkupShortLabels[$sk] ?? $sk }}
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-text-muted">-</span>
                                @endif
                            </td>
                            <td class="py-3 px-3">
                                @if($d->jurusans->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($d->jurusans as $jur)
                                            <span class="inline-block px-1.5 py-0.5 rounded bg-primary/10 text-primary text-[10px] font-bold">
                                                {{ $jur->kode }}
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-text-muted">-</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-text-secondary leading-relaxed">
                                {{ $d->alamat ?: '-' }}
                            </td>
                            <td class="py-3 px-3">{{ $d->kontak_nama ?: '-' }}</td>
                            <td class="py-3 px-3 text-text-secondary">{{ $d->pic_jabatan ?: '-' }}</td>
                            <td class="py-3 px-3 font-mono text-[11px] whitespace-nowrap">{{ $d->kontak_telepon ?: '-' }}</td>
                            <td class="py-3 px-3 text-center font-mono">{{ $d->tahun_pertama_mou ?: '-' }}</td>
                            <td class="py-3 px-3 text-center font-mono whitespace-nowrap">{{ $d->tanggal_mou ? $d->tanggal_mou->format('d/m/Y') : '-' }}</td>
                            <td class="py-3 px-3 text-center font-mono">{{ $d->tahun_habis_mou ?: '-' }}</td>
                            @if($canKelola)
                                <td class="py-3 px-3 text-right whitespace-nowrap space-x-2">
                                    <button type="button" wire:click="editDudi({{ $d->id }})" class="text-primary font-semibold hover:underline cursor-pointer">Edit</button>
                                    <button type="button" wire:click="deleteDudi({{ $d->id }})" wire:confirm="Hapus data DUDI / MoU {{ $d->nama }}?" class="text-rose-600 font-semibold hover:underline cursor-pointer">Hapus</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canKelola ? 12 : 11 }}" class="py-12 text-center text-text-secondary">
                                Tidak ada data DUDI / MoU yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($dudis->hasPages())
            <div class="p-4 border-t border-border">
                {{ $dudis->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Tambah / Edit DUDI / MoU -->
    @if($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4 overflow-y-auto"
             wire:keydown.escape="closeFormModal">
            <div class="bg-surface w-full max-w-3xl rounded-2xl border border-border shadow-xl overflow-hidden my-auto">
                <div class="px-6 py-4 border-b border-border flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-black text-text-main">{{ $editDudiId ? 'Edit Data DUDI / MoU' : 'Tambah Data DUDI / MoU' }}</h2>
                        <p class="text-[11px] text-text-secondary mt-0.5">Lengkapi identitas perusahaan, ruang lingkup kerja sama, PIC, dan masa berlaku MoU.</p>
                    </div>
                    <button type="button" wire:click="closeFormModal" class="text-text-secondary hover:text-text-main text-lg font-bold px-2 cursor-pointer">&times;</button>
                </div>

                <form wire:submit="saveDudi" class="p-6 space-y-5 max-h-[75vh] overflow-y-auto text-xs">
                    <!-- Bagian 1: Identitas Perusahaan -->
                    <div class="space-y-3">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-primary">1. Identitas Perusahaan &amp; Kerja Sama</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block font-semibold text-text-secondary mb-1">Nama Perusahaan <span class="text-rose-500">*</span></label>
                                <input type="text" wire:model="nama" placeholder="PT Teknologi Digital Nusantara" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('nama') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Kota / Kabupaten (Opsional)</label>
                                <input type="text" wire:model="kota" placeholder="Garut / Bandung" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('kota') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block font-semibold text-text-secondary mb-1">Alamat Perusahaan</label>
                            <textarea wire:model="alamat" rows="2" placeholder="Jl. Raya Industri No. 10..." class="w-full rounded-xl border-border bg-surface text-text-main text-xs"></textarea>
                            @error('alamat') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block font-semibold text-text-secondary mb-1.5">Kompetensi Keahlian</label>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                @foreach($jurusans as $jur)
                                    <label class="flex items-center gap-2 p-2 rounded-xl border border-border hover:bg-surface-hover/50 cursor-pointer select-none">
                                        <input type="checkbox" value="{{ $jur->id }}" wire:model="jurusanIds" class="rounded border-border text-primary">
                                        <span class="min-w-0">
                                            <span class="font-bold text-text-main block">{{ $jur->kode }}</span>
                                            <span class="text-[10px] text-text-secondary block truncate" title="{{ $jur->nama }}">{{ $jur->nama }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('jurusanIds') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block font-semibold text-text-secondary mb-1.5">Ruang Lingkup Kerja Sama</label>
                            <div class="space-y-2">
                                @foreach($ruangLingkupOptions as $scopeKey => $scopeLabel)
                                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl border border-border hover:bg-surface-hover/50 cursor-pointer select-none">
                                        <input type="checkbox" value="{{ $scopeKey }}" wire:model="ruangLingkup" class="mt-0.5 rounded border-border text-primary">
                                        <span class="text-text-main leading-snug">{{ $scopeLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('ruangLingkup') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Bagian 2: Data PIC -->
                    <div class="space-y-3 pt-2 border-t border-border">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-primary">2. Kontak PIC (Person In Charge)</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Nama PIC</label>
                                <input type="text" wire:model="namaPic" placeholder="Nama lengkap PIC" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('namaPic') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Jabatan PIC</label>
                                <input type="text" wire:model="jabatanPic" placeholder="HRD / Manajer / Direktur" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('jabatanPic') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Kontak PIC</label>
                                <input type="text" wire:model="kontakPic" placeholder="0812xxxx / email" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('kontakPic') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Bagian 3: Informasi MoU -->
                    <div class="space-y-3 pt-2 border-t border-border">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-primary">3. Informasi Masa Berlaku MoU</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Tahun Pertama Kali MoU</label>
                                <input type="number" min="1990" max="2100" wire:model="tahunPertamaMou" placeholder="Contoh: 2021" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('tahunPertamaMou') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Tanggal MoU</label>
                                <input type="date" wire:model="tanggalMou" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('tanggalMou') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Tahun Habis MoU</label>
                                <input type="number" min="1990" max="2100" wire:model="tahunHabisMou" placeholder="Contoh: 2028" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                @error('tahunHabisMou') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs text-text-main pt-1">
                            <input type="checkbox" wire:model="isActive" class="rounded border-border text-primary">
                            <span>Status Mitra Aktif (tampil pada pilihan penempatan siswa PKL)</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-border">
                        <button type="button" wire:click="closeFormModal" class="px-4 py-2 rounded-xl border border-border text-text-main font-semibold hover:bg-surface-hover cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">
                            {{ $editDudiId ? 'Simpan Perubahan' : 'Simpan DUDI / MoU' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Modal Impor Excel DUDI / MoU -->
    @if($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4 overflow-y-auto"
             wire:keydown.escape="closeImportModal">
            <div class="bg-surface w-full max-w-4xl rounded-2xl border border-border shadow-xl overflow-hidden my-auto">
                <div class="px-6 py-4 border-b border-border flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-black text-text-main">Impor Excel DUDI / MoU</h2>
                        <p class="text-[11px] text-text-secondary mt-0.5">Gunakan template 10 kolom sesuai urutan header. Data dengan nama perusahaan sama akan diperbarui.</p>
                    </div>
                    <button type="button" wire:click="closeImportModal" class="text-text-secondary hover:text-text-main text-lg font-bold px-2 cursor-pointer">&times;</button>
                </div>

                <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto text-xs">
                    <div class="flex flex-wrap items-end gap-3 p-4 rounded-xl bg-surface-hover/40 border border-border">
                        <div class="flex-1 min-w-[220px]">
                            <label class="block font-semibold text-text-secondary mb-1">File Excel (.xlsx / .xls)</label>
                            <input type="file" wire:model="importFile" accept=".xlsx,.xls" class="w-full text-xs text-text-main">
                            @error('importFile') <span class="text-[11px] text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <button type="button"
                                wire:click="runImportPreview"
                                wire:loading.attr="disabled"
                                class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">
                            Pratinjau Data
                        </button>
                        <a href="{{ route('pkl.dudi-mou.template-excel') }}" class="px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-surface-hover font-semibold text-text-main">
                            Unduh Template
                        </a>
                    </div>

                    @if($importPreview)
                        @if(!empty($importPreview['errors']))
                            <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 font-semibold">
                                @foreach($importPreview['errors'] as $err)
                                    <div>{{ $err }}</div>
                                @endforeach
                            </div>
                        @else
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div class="p-3 rounded-xl border border-border bg-surface">
                                    <div class="text-[10px] font-bold uppercase text-text-secondary">Total Baris</div>
                                    <div class="text-lg font-black text-text-main">{{ $importPreview['summary']['total'] }}</div>
                                </div>
                                <div class="p-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10">
                                    <div class="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-400">Data Baru</div>
                                    <div class="text-lg font-black text-emerald-700 dark:text-emerald-300">{{ $importPreview['summary']['new'] }}</div>
                                </div>
                                <div class="p-3 rounded-xl border border-sky-500/30 bg-sky-500/10">
                                    <div class="text-[10px] font-bold uppercase text-sky-700 dark:text-sky-400">Update</div>
                                    <div class="text-lg font-black text-sky-700 dark:text-sky-300">{{ $importPreview['summary']['update'] }}</div>
                                </div>
                                <div class="p-3 rounded-xl border border-amber-500/30 bg-amber-500/10">
                                    <div class="text-[10px] font-bold uppercase text-amber-700 dark:text-amber-400">Peringatan</div>
                                    <div class="text-lg font-black text-amber-700 dark:text-amber-300">{{ $importPreview['summary']['warnings'] }}</div>
                                </div>
                            </div>

                            <div class="border border-border rounded-xl overflow-x-auto max-h-72">
                                <table class="w-full text-left border-collapse text-[11px]">
                                    <thead>
                                        <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                                            <th class="py-2 px-2">Baris</th>
                                            <th class="py-2 px-2">Aksi</th>
                                            <th class="py-2 px-2">Nama Perusahaan</th>
                                            <th class="py-2 px-2">Jurusan</th>
                                            <th class="py-2 px-2">Ruang Lingkup</th>
                                            <th class="py-2 px-2">PIC</th>
                                            <th class="py-2 px-2">MoU</th>
                                            <th class="py-2 px-2">Catatan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border text-text-main">
                                        @foreach($importPreview['rows'] as $row)
                                            <tr>
                                                <td class="py-2 px-2 font-mono">{{ $row['row_number'] }}</td>
                                                <td class="py-2 px-2">
                                                    <span class="px-1.5 py-0.5 rounded font-bold text-[10px] {{ $row['action'] === 'create' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300' }}">
                                                        {{ $row['action'] === 'create' ? 'BARU' : 'UPDATE' }}
                                                    </span>
                                                </td>
                                                <td class="py-2 px-2 font-semibold">{{ $row['nama'] }}</td>
                                                <td class="py-2 px-2">{{ !empty($row['jurusan_kodes']) ? implode(', ', $row['jurusan_kodes']) : '-' }}</td>
                                                <td class="py-2 px-2">{{ count($row['ruang_lingkup']) }} item</td>
                                                <td class="py-2 px-2">{{ $row['kontak_nama'] ?: '-' }}</td>
                                                <td class="py-2 px-2 font-mono">{{ $row['tahun_pertama_mou'] ?: '-' }} / {{ $row['tanggal_mou'] ?: '-' }} / {{ $row['tahun_habis_mou'] ?: '-' }}</td>
                                                <td class="py-2 px-2 text-amber-700 dark:text-amber-300">
                                                    {{ !empty($row['warnings']) ? implode('; ', $row['warnings']) : '-' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" wire:click="closeImportModal" class="px-4 py-2 rounded-xl border border-border text-text-main font-semibold cursor-pointer">Batal</button>
                                <button type="button" wire:click="commitImport" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
                                    Konfirmasi Impor ({{ $importPreview['summary']['total'] }} Data)
                                </button>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
