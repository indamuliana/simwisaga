<div class="space-y-6">
    <!-- Header Navigasi Sub-Modul Kepesantrenan -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b border-border pb-4">
        <div>
            <h2 class="text-2xl font-bold text-text-main flex items-center gap-2">
                <svg class="w-7 h-7 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
                Absen Sholat Santri
            </h2>
            <p class="text-sm text-text-secondary mt-1">
                Pencatatan kehadiran sholat berjamaah (Tahajud, Magrib, Isya) khusus santri Program Unggulan.
            </p>
        </div>

        <!-- Tab Navigasi Submodul -->
        <div class="flex items-center gap-1.5 bg-surface-hover p-1.5 rounded-xl border border-border overflow-x-auto max-w-full">
            <a href="{{ route('pesantren.kamar') }}" class="px-3.5 py-1.5 rounded-lg text-sm font-medium text-text-secondary hover:text-text-main hover:bg-surface whitespace-nowrap">
                Kamar & Asrama
            </a>
            <a href="{{ route('pesantren.hafalan') }}" class="px-3.5 py-1.5 rounded-lg text-sm font-medium text-text-secondary hover:text-text-main hover:bg-surface whitespace-nowrap">
                Input Hafalan
            </a>
            <a href="{{ route('pesantren.rekap') }}" class="px-3.5 py-1.5 rounded-lg text-sm font-medium text-text-secondary hover:text-text-main hover:bg-surface whitespace-nowrap">
                Rekap & Rank MLBB
            </a>
            <a href="{{ route('pesantren.halaqoh') }}" class="px-3.5 py-1.5 rounded-lg text-sm font-medium text-text-secondary hover:text-text-main hover:bg-surface whitespace-nowrap">
                Absensi Kajian
            </a>
            <a href="{{ route('pesantren.sholat') }}" class="px-3.5 py-1.5 rounded-lg text-sm font-semibold bg-white dark:bg-gray-800 text-indigo-600 shadow-xs whitespace-nowrap">
                Absen Sholat
            </a>
        </div>
    </div>

    <!-- Alert Notifikasi -->
    @if(session()->has('message'))
        <div class="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 rounded-xl text-emerald-800 dark:text-emerald-200 text-sm flex items-center justify-between">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>{{ session('message') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    <!-- Sub-Tab Utama: Input vs Rekap -->
    <div class="flex flex-wrap items-center gap-2 border-b border-border pb-1">
        <button type="button" wire:click="$set('activeTab', 'input')"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-all flex items-center gap-2
                {{ $activeTab === 'input' ? 'bg-indigo-600 text-white shadow-md' : 'text-text-secondary hover:text-text-main hover:bg-surface-hover' }}">
            <span>🕌</span>
            <span>1. Input Absen Sholat</span>
        </button>

        <button type="button" wire:click="$set('activeTab', 'rekap')"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-all flex items-center gap-2
                {{ $activeTab === 'rekap' ? 'bg-indigo-600 text-white shadow-md' : 'text-text-secondary hover:text-text-main hover:bg-surface-hover' }}">
            <span>📊</span>
            <span>2. Rekap Absen Sholat</span>
        </button>
    </div>

    <!-- ==================== TAB 1: INPUT ABSEN SHOLAT ==================== -->
    @if($activeTab === 'input')
        <div class="space-y-4">
            <!-- Toolbar Filter & Pengaturan Sesi Sholat -->
            <div class="bg-surface p-4 sm:p-5 rounded-2xl border border-border shadow-xs space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                    <div class="lg:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Tanggal</label>
                        <input type="date" wire:model.live="tanggal" class="input w-full text-sm font-semibold">
                    </div>

                    <div class="lg:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Waktu Sholat</label>
                        <select wire:model.live="waktuSholat" class="select w-full text-sm font-semibold">
                            @foreach(\App\Modules\Kepesantrenan\Models\PesantrenSholatPresensi::WAKTU_SHOLAT_OPTIONS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lg:col-span-3">
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Filter Kamar</label>
                        <select wire:model.live="filterKamar" class="select w-full text-sm">
                            <option value="">Semua Kamar (Semua Santri)</option>
                            <option value="none">Belum Masuk Kamar</option>
                            @foreach($kamars as $k)
                                <option value="{{ $k->id }}">{{ $k->nama_kamar }} ({{ $k->jenis_kelamin === 'L' ? 'Putra' : 'Putri' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Gender</label>
                        <select wire:model.live="filterGender" class="select w-full text-sm">
                            <option value="">Semua Gender</option>
                            <option value="L">Ikhwan (Putra)</option>
                            <option value="P">Akhwat (Putri)</option>
                        </select>
                    </div>

                    <div class="lg:col-span-3">
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Cari Nama Santri</label>
                        <div class="relative">
                            <input type="text"
                                   wire:model.live.debounce.250ms="search"
                                   placeholder="Ketik nama / NISN / NIPD..."
                                   class="input pl-9 pr-8 w-full text-sm"
                                   autocomplete="off">
                            <svg class="w-4 h-4 text-text-secondary absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                            @if($search !== '')
                                <button type="button" wire:click="$set('search', '')" class="absolute right-2.5 top-2.5 text-text-muted hover:text-text-main text-sm leading-none">&times;</button>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Catatan Sesi & Ringkasan + Tombol Hadir Semua / Simpan -->
                <div class="pt-3 border-t border-border flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <span class="px-2.5 py-1 rounded-lg bg-surface-hover border border-border font-bold text-text-main">
                            Tampil: {{ $summaryCounts['total'] }} Santri
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 font-bold border border-emerald-200 dark:border-emerald-800">
                            Hadir: {{ $summaryCounts['H'] }}
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 font-bold border border-purple-200 dark:border-purple-800">
                            Terlambat: {{ $summaryCounts['T'] }}
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 font-bold border border-amber-200 dark:border-amber-800">
                            Sakit: {{ $summaryCounts['S'] }}
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 font-bold border border-sky-200 dark:border-sky-800">
                            Izin: {{ $summaryCounts['I'] }}
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 font-bold border border-rose-200 dark:border-rose-800">
                            Alpa: {{ $summaryCounts['A'] }}
                        </span>
                        <span class="px-2 py-1 rounded-lg bg-surface-hover text-text-muted font-semibold border border-border">
                            Belum Diabsen: {{ $summaryCounts['belum'] }}
                        </span>
                    </div>

                    @if($this->canInput)
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text"
                                   wire:model="sesiCatatan"
                                   placeholder="Catatan sesi sholat (opsional)..."
                                   class="input text-xs w-full sm:w-56">
                            @if($inputSiswas->isNotEmpty())
                                <button type="button"
                                        wire:click="hadirSemua"
                                        class="btn text-xs py-2 px-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold flex items-center gap-1.5 shadow-xs whitespace-nowrap">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Hadir Semua</span>
                                </button>
                            @endif
                            <button type="button"
                                    wire:click="save"
                                    wire:loading.attr="disabled"
                                    class="btn btn-primary text-xs py-2 px-4 bg-indigo-600 hover:bg-indigo-700 text-white font-bold flex items-center gap-1.5 shadow-sm whitespace-nowrap">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                                <span>Simpan Absen Sholat</span>
                            </button>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Tabel Input Absen Santri -->
            <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-surface-hover/80 text-text-secondary border-b border-border font-bold uppercase text-[11px]">
                            <tr>
                                <th class="p-3.5 w-12 text-center">No</th>
                                <th class="p-3.5">Nama Santri</th>
                                <th class="p-3.5">Kamar & Rombel</th>
                                <th class="p-3.5 text-center">Status Kehadiran</th>
                                <th class="p-3.5">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse($inputSiswas as $idx => $siswa)
                                @php
                                    $currentStatus = $absensiMap[$siswa->id] ?? null;
                                    $kamarNama = $siswa->pesantrenKamars->first()?->nama_kamar;
                                @endphp
                                <tr wire:key="sholat-row-{{ $siswa->id }}" class="hover:bg-surface-hover/40 transition-colors {{ $currentStatus === null ? 'bg-surface' : '' }}">
                                    <td class="p-3.5 text-center text-text-muted font-bold">{{ $idx + 1 }}</td>
                                    <td class="p-3.5">
                                        <div class="font-bold text-text-main flex items-center gap-1.5">
                                            <span>{{ $siswa->nama }}</span>
                                            <span class="px-1.5 py-0.2 rounded text-[10px] font-bold {{ $siswa->jk === 'L' ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/50 dark:text-blue-300' : 'bg-pink-100 text-pink-800 dark:bg-pink-950/50 dark:text-pink-300' }}">
                                                {{ $siswa->jk }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-text-muted">NISN: {{ $siswa->nisn ?? '-' }} &bull; NIPD: {{ $siswa->nipd ?? '-' }}</div>
                                    </td>
                                    <td class="p-3.5">
                                        @if($kamarNama)
                                            <div class="font-semibold text-text-main">🛏️ {{ $kamarNama }}</div>
                                        @else
                                            <div class="text-[11px] italic text-text-muted">Belum Masuk Kamar</div>
                                        @endif
                                        <div class="text-[11px] text-text-secondary">{{ $siswa->rombel?->nama ?? '-' }}</div>
                                    </td>

                                    <td class="p-3.5 text-center">
                                        <div class="inline-flex flex-wrap items-center justify-center gap-1">
                                            <div class="inline-flex flex-wrap justify-center rounded-lg border border-border p-0.5 bg-surface-hover gap-0.5">
                                                <button type="button"
                                                        wire:click="setStatus({{ $siswa->id }}, 'H')"
                                                        @disabled(!$this->canInput)
                                                        class="px-2.5 py-1 text-xs font-black rounded transition-all {{ $currentStatus === 'H' ? 'bg-emerald-600 text-white shadow-xs' : 'text-text-muted hover:text-text-main' }}">
                                                    Hadir
                                                </button>
                                                <button type="button"
                                                        wire:click="setStatus({{ $siswa->id }}, 'T')"
                                                        @disabled(!$this->canInput)
                                                        class="px-2.5 py-1 text-xs font-black rounded transition-all {{ $currentStatus === 'T' ? 'bg-purple-600 text-white shadow-xs' : 'text-text-muted hover:text-text-main' }}">
                                                    Terlambat
                                                </button>
                                                <button type="button"
                                                        wire:click="setStatus({{ $siswa->id }}, 'S')"
                                                        @disabled(!$this->canInput)
                                                        class="px-2.5 py-1 text-xs font-black rounded transition-all {{ $currentStatus === 'S' ? 'bg-amber-500 text-white shadow-xs' : 'text-text-muted hover:text-text-main' }}">
                                                    Sakit
                                                </button>
                                                <button type="button"
                                                        wire:click="setStatus({{ $siswa->id }}, 'I')"
                                                        @disabled(!$this->canInput)
                                                        class="px-2.5 py-1 text-xs font-black rounded transition-all {{ $currentStatus === 'I' ? 'bg-blue-600 text-white shadow-xs' : 'text-text-muted hover:text-text-main' }}">
                                                    Izin
                                                </button>
                                                <button type="button"
                                                        wire:click="setStatus({{ $siswa->id }}, 'A')"
                                                        @disabled(!$this->canInput)
                                                        class="px-2.5 py-1 text-xs font-black rounded transition-all {{ $currentStatus === 'A' ? 'bg-rose-600 text-white shadow-xs' : 'text-text-muted hover:text-text-main' }}">
                                                    Alpa
                                                </button>
                                            </div>

                                            @if($this->canInput && $currentStatus !== null)
                                                <button type="button"
                                                        wire:click="resetStatus({{ $siswa->id }})"
                                                        title="Kosongkan status santri ini"
                                                        class="px-2 py-1 rounded-lg border border-border text-[11px] text-text-muted hover:text-rose-600 hover:bg-surface-hover">
                                                    &times;
                                                </button>
                                            @endif
                                        </div>
                                        @if($currentStatus === null)
                                            <div class="text-[10px] text-text-muted italic mt-1">Belum diabsen</div>
                                        @endif
                                    </td>

                                    <td class="p-3.5">
                                        <input type="text"
                                               wire:model="absensiNotes.{{ $siswa->id }}"
                                               @disabled(!$this->canInput)
                                               placeholder="Catatan jika T/S/I/A..."
                                               class="input text-xs w-full py-1">
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="p-10 text-center text-text-muted">
                                        Tidak ada santri Program Unggulan yang cocok dengan filter saat ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($this->canInput && $inputSiswas->isNotEmpty())
                    <div class="p-4 bg-surface-hover/50 border-t border-border flex flex-wrap items-center justify-between gap-3">
                        <span class="text-xs text-text-secondary">
                            Pastikan menekan <strong>Simpan Absen Sholat</strong> setelah selesai menandai kehadiran.
                        </span>
                        <button type="button"
                                wire:click="save"
                                wire:loading.attr="disabled"
                                class="btn btn-primary text-sm px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white flex items-center gap-2 shadow-md">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Simpan Absen Sholat</span>
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- ==================== TAB 2: REKAP ABSEN SHOLAT ==================== -->
    @if($activeTab === 'rekap')
        <div class="space-y-6">
            <!-- Filter Bar Rekap -->
            <div class="bg-surface p-4 sm:p-5 rounded-2xl border border-border shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-border">
                    <div>
                        <h3 class="text-sm font-bold text-text-main flex items-center gap-2">
                            <span>📊</span>
                            <span>Filter Rekapitulasi Absen Sholat</span>
                        </h3>
                        <p class="text-xs text-text-secondary">Pilih rentang tanggal, waktu sholat, kamar, dan gender santri.</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <span class="text-text-muted text-[11px] font-bold uppercase mr-1">Preset:</span>
                        <button type="button" wire:click="setDatePreset('today')" class="px-2.5 py-1 rounded-lg bg-surface-hover hover:bg-indigo-50 hover:text-indigo-600 font-semibold border border-border">
                            Hari Ini
                        </button>
                        <button type="button" wire:click="setDatePreset('week')" class="px-2.5 py-1 rounded-lg bg-surface-hover hover:bg-indigo-50 hover:text-indigo-600 font-semibold border border-border">
                            7 Hari
                        </button>
                        <button type="button" wire:click="setDatePreset('month')" class="px-2.5 py-1 rounded-lg bg-surface-hover hover:bg-indigo-50 hover:text-indigo-600 font-semibold border border-border">
                            Bulan Ini
                        </button>
                        <button type="button" wire:click="setDatePreset('last_month')" class="px-2.5 py-1 rounded-lg bg-surface-hover hover:bg-indigo-50 hover:text-indigo-600 font-semibold border border-border">
                            Bulan Lalu
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Tanggal Mulai</label>
                        <input type="date" wire:model.live="rekapTanggalMulai" class="input w-full text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Tanggal Selesai</label>
                        <input type="date" wire:model.live="rekapTanggalSelesai" class="input w-full text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Waktu Sholat</label>
                        <select wire:model.live="rekapWaktuSholat" class="select w-full text-xs font-semibold">
                            <option value="">Semua Waktu Sholat</option>
                            @foreach(\App\Modules\Kepesantrenan\Models\PesantrenSholatPresensi::WAKTU_SHOLAT_OPTIONS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Filter Kamar</label>
                        <select wire:model.live="rekapKamarId" class="select w-full text-xs font-semibold">
                            <option value="">Semua Kamar</option>
                            <option value="none">Belum Masuk Kamar</option>
                            @foreach($kamars as $k)
                                <option value="{{ $k->id }}">{{ $k->nama_kamar }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-text-secondary mb-1">Filter Gender</label>
                        <select wire:model.live="rekapGender" class="select w-full text-xs font-semibold">
                            <option value="">Semua Gender</option>
                            <option value="L">Ikhwan (Putra)</option>
                            <option value="P">Akhwat (Putri)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- KPI Ringkasan -->
            <div class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-text-secondary">Pertemuan Sholat</div>
                        <div class="text-2xl font-black text-text-main mt-1">{{ $globalStats->total_pertemuan ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Sesi sholat tercatat</div>
                    </div>
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-text-secondary">Rata-rata Kehadiran (H + T)</div>
                        <div class="text-2xl font-black text-indigo-600 mt-1">{{ $globalPersen }}%</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Hadir tepat waktu + Terlambat</div>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-emerald-600">Total Hadir (H)</div>
                        <div class="text-2xl font-black text-emerald-600 mt-1">{{ $globalStats->total_h ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Santri hadir</div>
                    </div>
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-purple-600">Total Terlambat (T)</div>
                        <div class="text-2xl font-black text-purple-600 mt-1">{{ $globalStats->total_t ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Santri terlambat</div>
                    </div>
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-amber-600">Total Sakit (S)</div>
                        <div class="text-2xl font-black text-amber-600 mt-1">{{ $globalStats->total_s ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Santri sakit</div>
                    </div>
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs">
                        <div class="text-[11px] font-bold uppercase text-sky-600">Total Izin (I)</div>
                        <div class="text-2xl font-black text-sky-600 mt-1">{{ $globalStats->total_i ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Santri izin</div>
                    </div>
                    <div class="bg-surface p-4 rounded-2xl border border-border shadow-xs col-span-2 sm:col-span-1">
                        <div class="text-[11px] font-bold uppercase text-rose-600">Total Alpa (A)</div>
                        <div class="text-2xl font-black text-rose-600 mt-1">{{ $globalStats->total_a ?? 0 }}</div>
                        <div class="text-[11px] text-text-muted mt-0.5">Santri alpa</div>
                    </div>
                </div>
            </div>

            <!-- Sub-tab Rekap: Per Santri vs Per Kamar -->
            <div class="flex items-center gap-2 border-b border-border pb-2">
                <button type="button" wire:click="$set('rekapSubTab', 'siswa')"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all flex items-center gap-2
                        {{ $rekapSubTab === 'siswa' ? 'bg-indigo-600 text-white shadow-xs' : 'text-text-secondary hover:text-text-main hover:bg-surface-hover' }}">
                    <span>👤</span>
                    <span>1. Rekap Per Santri</span>
                </button>
                <button type="button" wire:click="$set('rekapSubTab', 'kamar')"
                        class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all flex items-center gap-2
                        {{ $rekapSubTab === 'kamar' ? 'bg-indigo-600 text-white shadow-xs' : 'text-text-secondary hover:text-text-main hover:bg-surface-hover' }}">
                    <span>🛏️</span>
                    <span>2. Rekap Per Kamar</span>
                </button>
            </div>

            <!-- TABEL REKAP PER SANTRI -->
            @if($rekapSubTab === 'siswa')
                <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                    <div class="p-4 border-b border-border flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                        <div>
                            <h4 class="text-sm font-bold text-text-main">Tabel Kehadiran Sholat Per Santri</h4>
                            <p class="text-xs text-text-secondary">Akumulasi absen sholat santri Program Unggulan pada periode terpilih.</p>
                        </div>
                        <div class="w-full sm:w-64">
                            <input type="text" wire:model.live.debounce.300ms="rekapSearchSiswa" placeholder="Cari nama / NISN santri..." class="input w-full text-xs">
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[11px] tracking-wider">
                                    <th class="p-3 w-10 text-center font-bold">No</th>
                                    <th class="p-3 font-bold">Santri</th>
                                    <th class="p-3 font-bold">Kamar & Rombel</th>
                                    <th class="p-3 text-center font-bold text-emerald-600" title="Hadir">H</th>
                                    <th class="p-3 text-center font-bold text-purple-600" title="Terlambat">T</th>
                                    <th class="p-3 text-center font-bold text-amber-600" title="Sakit">S</th>
                                    <th class="p-3 text-center font-bold text-sky-600" title="Izin">I</th>
                                    <th class="p-3 text-center font-bold text-rose-600" title="Alpa">A</th>
                                    <th class="p-3 text-center font-bold">Total Sesi</th>
                                    <th class="p-3 font-bold w-36">Kehadiran</th>
                                    <th class="p-3 text-center font-bold w-20">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @forelse($rekapSiswas as $idx => $s)
                                    <tr class="hover:bg-surface-hover/40 transition-colors">
                                        <td class="p-3 text-center text-text-muted font-medium">{{ $idx + 1 }}</td>
                                        <td class="p-3">
                                            <div class="font-bold text-text-main">{{ $s->nama }}</div>
                                            <div class="text-[11px] text-text-muted">NISN: {{ $s->nisn ?? '-' }} &bull; {{ $s->jk }}</div>
                                        </td>
                                        <td class="p-3">
                                            <div class="text-text-main font-medium">🛏️ {{ $s->kamar }}</div>
                                            <div class="text-[11px] text-text-muted">{{ $s->rombel }}</div>
                                        </td>
                                        <td class="p-3 text-center font-bold text-emerald-600">{{ $s->h }}</td>
                                        <td class="p-3 text-center font-bold text-purple-600">{{ $s->t }}</td>
                                        <td class="p-3 text-center font-bold text-amber-600">{{ $s->s }}</td>
                                        <td class="p-3 text-center font-bold text-sky-600">{{ $s->i }}</td>
                                        <td class="p-3 text-center font-bold text-rose-600">{{ $s->a }}</td>
                                        <td class="p-3 text-center font-bold text-text-main">{{ $s->total_sesi }}</td>
                                        <td class="p-3">
                                            <div class="flex items-center justify-between text-[11px] font-bold mb-1">
                                                <span class="{{ $s->persen >= 80 ? 'text-emerald-600' : ($s->persen >= 60 ? 'text-amber-600' : 'text-rose-600') }}">
                                                    {{ $s->persen }}%
                                                </span>
                                            </div>
                                            <div class="w-full bg-surface-hover h-2 rounded-full overflow-hidden border border-border/50">
                                                <div class="h-full rounded-full {{ $s->persen >= 80 ? 'bg-emerald-500' : ($s->persen >= 60 ? 'bg-amber-500' : 'bg-rose-500') }}"
                                                     style="width: {{ $s->persen }}%"></div>
                                            </div>
                                        </td>
                                        <td class="p-3 text-center">
                                            <button type="button" wire:click="openDetailSiswa({{ $s->id }})" class="btn btn-secondary text-xs px-2.5 py-1">
                                                Detail
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" class="py-8 text-center text-text-muted">
                                            Tidak ada data santri yang cocok dengan filter.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <!-- TABEL REKAP PER KAMAR -->
            @if($rekapSubTab === 'kamar')
                <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-hidden">
                    <div class="p-4 border-b border-border">
                        <h4 class="text-sm font-bold text-text-main">Tabel Rekapitulasi Absen Sholat Per Kamar</h4>
                        <p class="text-xs text-text-secondary">Akumulasi kehadiran sholat santri Program Unggulan di masing-masing kamar asrama.</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[11px] tracking-wider">
                                    <th class="p-3 w-10 text-center font-bold">No</th>
                                    <th class="p-3 font-bold">Kamar / Asrama</th>
                                    <th class="p-3 font-bold">Musrif / PJ</th>
                                    <th class="p-3 text-center font-bold">Santri</th>
                                    <th class="p-3 text-center font-bold text-emerald-600">Total H</th>
                                    <th class="p-3 text-center font-bold text-purple-600">Total T</th>
                                    <th class="p-3 text-center font-bold text-amber-600">Total S</th>
                                    <th class="p-3 text-center font-bold text-sky-600">Total I</th>
                                    <th class="p-3 text-center font-bold text-rose-600">Total A</th>
                                    <th class="p-3 text-center font-bold">Total Sesi</th>
                                    <th class="p-3 font-bold w-40">Kehadiran Kamar</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @forelse($rekapKamars as $idx => $k)
                                    <tr class="hover:bg-surface-hover/40 transition-colors">
                                        <td class="p-3 text-center text-text-muted font-medium">{{ $idx + 1 }}</td>
                                        <td class="p-3 font-bold text-text-main">
                                            🛏️ {{ $k->nama_kamar }}
                                            <div class="text-[11px] text-text-muted font-normal">Gedung: {{ $k->gedung }}</div>
                                        </td>
                                        <td class="p-3 text-text-secondary font-medium">{{ $k->musrif }}</td>
                                        <td class="p-3 text-center font-bold text-text-main">{{ $k->total_santri }} santri</td>
                                        <td class="p-3 text-center font-bold text-emerald-600">{{ $k->h }}</td>
                                        <td class="p-3 text-center font-bold text-purple-600">{{ $k->t }}</td>
                                        <td class="p-3 text-center font-bold text-amber-600">{{ $k->s }}</td>
                                        <td class="p-3 text-center font-bold text-sky-600">{{ $k->i }}</td>
                                        <td class="p-3 text-center font-bold text-rose-600">{{ $k->a }}</td>
                                        <td class="p-3 text-center font-bold text-text-main">{{ $k->total_sesi }}</td>
                                        <td class="p-3">
                                            <div class="flex items-center justify-between text-[11px] font-bold mb-1">
                                                <span class="{{ $k->persen >= 80 ? 'text-emerald-600' : ($k->persen >= 60 ? 'text-amber-600' : 'text-rose-600') }}">
                                                    {{ $k->persen }}%
                                                </span>
                                            </div>
                                            <div class="w-full bg-surface-hover h-2 rounded-full overflow-hidden border border-border/50">
                                                <div class="h-full rounded-full {{ $k->persen >= 80 ? 'bg-emerald-500' : ($k->persen >= 60 ? 'bg-amber-500' : 'bg-rose-500') }}"
                                                     style="width: {{ $k->persen }}%"></div>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" class="py-8 text-center text-text-muted">
                                            Belum ada data kamar asrama.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif

    <!-- Modal Detail Riwayat Absen Sholat Santri -->
    @if($showDetailModal && $detailSiswa)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-surface rounded-2xl border border-border shadow-2xl w-full max-w-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                <div class="px-6 py-4 border-b border-border flex items-center justify-between bg-surface-hover/40">
                    <div>
                        <h3 class="text-base font-bold text-text-main flex items-center gap-2">
                            <span>🕌</span>
                            <span>Riwayat Detail Absen Sholat Santri</span>
                        </h3>
                        <p class="text-xs text-text-secondary mt-0.5">
                            {{ $detailSiswa->nama }} &bull; NISN: {{ $detailSiswa->nisn ?? '-' }} ({{ $detailSiswa->rombel?->nama ?? '-' }})
                        </p>
                    </div>
                    <button wire:click="closeDetailSiswa" class="text-text-muted hover:text-text-main text-2xl font-bold">&times;</button>
                </div>

                <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs bg-surface-hover/50 p-3 rounded-xl border border-border">
                        <div>
                            <span class="text-text-muted block">Kamar:</span>
                            <span class="font-bold text-text-main">{{ $detailSiswa->pesantrenKamars->first()?->nama_kamar ?? 'Belum Masuk Kamar' }}</span>
                        </div>
                        <div>
                            <span class="text-text-muted block">Rayon:</span>
                            <span class="font-bold text-text-main">{{ $detailSiswa->rayon?->nama ?? '-' }}</span>
                        </div>
                        <div>
                            <span class="text-text-muted block">Periode Rekap:</span>
                            <span class="font-semibold text-text-secondary">{{ $rekapTanggalMulai }} s/d {{ $rekapTanggalSelesai }}</span>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-text-secondary mb-2">Log Kehadiran Sholat</h4>
                        <div class="border border-border rounded-xl overflow-hidden">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="bg-surface-hover text-text-secondary font-bold border-b border-border uppercase text-[11px]">
                                        <th class="p-2.5">Tanggal</th>
                                        <th class="p-2.5">Waktu Sholat</th>
                                        <th class="p-2.5 text-center">Status</th>
                                        <th class="p-2.5">Catatan / Alasan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    @forelse($detailPresensis as $dp)
                                        <tr class="hover:bg-surface-hover/30">
                                            <td class="p-2.5 font-semibold text-text-main whitespace-nowrap">
                                                {{ \Carbon\Carbon::parse($dp->presensi?->tanggal)->translatedFormat('d M Y') }}
                                            </td>
                                            <td class="p-2.5 font-medium text-text-main whitespace-nowrap">
                                                {{ \App\Modules\Kepesantrenan\Models\PesantrenSholatPresensi::waktuLabel($dp->presensi?->waktu_sholat) }}
                                            </td>
                                            <td class="p-2.5 text-center">
                                                @if($dp->status === 'H')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500 text-white">Hadir</span>
                                                @elseif($dp->status === 'T')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-purple-600 text-white">Terlambat</span>
                                                @elseif($dp->status === 'S')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-500 text-white">Sakit</span>
                                                @elseif($dp->status === 'I')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-500 text-white">Izin</span>
                                                @elseif($dp->status === 'A')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-500 text-white">Alpa</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-gray-200 text-gray-700">-</span>
                                                @endif
                                            </td>
                                            <td class="p-2.5 text-text-secondary">
                                                {{ $dp->catatan ?: '-' }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="py-6 text-center text-text-muted">
                                                Belum ada catatan absen sholat pada rentang tanggal ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-3.5 bg-surface-hover/50 border-t border-border flex justify-end">
                    <button wire:click="closeDetailSiswa" class="btn btn-secondary text-sm">Tutup</button>
                </div>
            </div>
        </div>
    @endif
</div>
