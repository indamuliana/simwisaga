<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface p-6 rounded-2xl border border-border shadow-xs">
        <div>
            <div class="text-xs font-semibold text-primary uppercase tracking-wider mb-1">Kurikulum &bull; Submodul PKL</div>
            <h1 class="text-2xl font-black text-text-main tracking-tight">Penilaian DUDI &amp; Sidang PKL</h1>
            <p class="text-xs text-text-secondary mt-1">
                Input Nilai Lapangan DUDI (4 TP skala 0–100) dan Nilai Sidang Sekolah (4 komponen / 13 aspek skala 0–100).
            </p>
        </div>
        @if($canCetak && $selectedRombelId && $penempatans->isNotEmpty())
            <a href="{{ route('rapor.cetak-massal.pkl', ['scope' => 'rombel', 'target_id' => $selectedRombelId, 'semester_id' => $selectedSemesterId, 'tanggal' => date('Y-m-d')]) }}"
               target="_blank"
               class="px-4 py-2.5 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold shadow-xs">
                Cetak Massal Rapor PKL
            </a>
        @endif
    </div>

    @if(session('pkl_success'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">{{ session('pkl_success') }}</div>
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
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Nama / NISN..." class="w-full text-xs rounded-xl border-border bg-surface text-text-main">
        </div>
    </div>

    <div class="bg-surface rounded-2xl border border-border shadow-xs overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-surface-hover/70 border-b border-border text-text-secondary uppercase text-[10px] font-bold">
                    <th class="py-3 px-4">Siswa &amp; DU/DI</th>
                    <th class="py-3 px-3 text-center">Nilai DUDI<br>(4 TP)</th>
                    <th class="py-3 px-3 text-center">Nilai Sidang<br>(4 Komponen)</th>
                    <th class="py-3 px-3 text-center">Nilai Akhir</th>
                    <th class="py-3 px-3 text-center">S/I/A</th>
                    <th class="py-3 px-4 text-center">Status</th>
                    <th class="py-3 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border text-text-main">
                @forelse($penempatans as $p)
                    @php $na = $p->nilaiAkhir; @endphp
                    <tr class="hover:bg-surface-hover/40">
                        <td class="py-3 px-4">
                            <div class="font-bold">{{ $p->siswa?->nama }}</div>
                            <div class="text-[10px] text-text-secondary">{{ $p->dudi?->nama }} &bull; Bobot {{ $p->periode?->bobot_dudi ?? 60 }}/{{ $p->periode?->bobot_sidang ?? 40 }}</div>
                        </td>
                        <td class="py-3 px-3 text-center font-mono">{{ $na?->nilai_dudi !== null ? number_format($na->nilai_dudi, 1) : '-' }}</td>
                        <td class="py-3 px-3 text-center font-mono">{{ $na?->nilai_sidang !== null ? number_format($na->nilai_sidang, 1) : '-' }}</td>
                        <td class="py-3 px-3 text-center font-mono font-bold text-sm">{{ $na?->nilai_akhir !== null ? number_format($na->nilai_akhir, 0) : '-' }}</td>
                        <td class="py-3 px-3 text-center font-mono text-[11px]">{{ $p->sakit }}/{{ $p->izin }}/{{ $p->alpa }}</td>
                        <td class="py-3 px-4 text-center">
                            @if(($na?->status ?? '') === 'kompeten')
                                <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold">Kompeten</span>
                            @elseif(($na?->status ?? '') === 'belum_kompeten')
                                <span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-700 dark:text-rose-300 text-[10px] font-bold">Perlu Bimbingan</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-bold">Belum Lengkap</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-right space-x-2 whitespace-nowrap">
                            @if($canNilai)
                                <button type="button" wire:click="openGradeModal({{ $p->id }}, 'dudi')" class="px-2.5 py-1.5 rounded-lg bg-primary text-white text-[11px] font-bold cursor-pointer">Nilai</button>
                            @endif
                            @if($canCetak)
                                <a href="{{ route('rapor.cetak.pkl', ['siswa_id' => $p->siswa_id, 'semester_id' => $selectedSemesterId, 'tanggal' => date('Y-m-d')]) }}"
                                   target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg border border-border hover:bg-surface-hover text-[11px] font-semibold">
                                    Rapor PKL
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-text-secondary">Belum ada penempatan PKL pada rombel ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Modal Input Nilai DUDI & Rubrik Sidang -->
    @if($showGradeModal)
        @php $preview = $this->livePreview; @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <form wire:submit="saveGrades" class="w-full max-w-4xl max-h-[90vh] flex flex-col rounded-2xl bg-surface border border-border shadow-2xl text-xs text-text-main overflow-hidden">
                <div class="px-6 py-4 border-b border-border flex items-center justify-between bg-surface-hover/50">
                    <div>
                        <h3 class="text-sm font-bold">{{ $activeSiswaNama }} — {{ $activeDudiNama }}</h3>
                        <p class="text-[11px] text-text-secondary">
                            DUDI ({{ $activeBobotDudi }}%): <strong>{{ $preview['dudi'] !== null ? number_format($preview['dudi'], 2) : '-' }}</strong> &bull;
                            Sidang ({{ $activeBobotSidang }}%): <strong>{{ $preview['sidang'] !== null ? number_format($preview['sidang'], 2) : '-' }}</strong> &bull;
                            Nilai Akhir: <strong class="text-primary">{{ $preview['akhir'] !== null ? number_format($preview['akhir'], 2) : 'Belum Lengkap' }}</strong>
                        </p>
                    </div>
                    <button type="button" wire:click="$set('showGradeModal', false)" class="text-xl font-bold text-text-muted cursor-pointer">&times;</button>
                </div>

                <div class="px-6 pt-3 flex gap-2 border-b border-border">
                    <button type="button" wire:click="$set('gradeTab', 'dudi')" class="px-4 py-2 text-xs font-bold border-b-2 cursor-pointer {{ $gradeTab === 'dudi' ? 'border-primary text-primary' : 'border-transparent text-text-secondary' }}">
                        1. Nilai DUDI (4 TP), Absensi &amp; Catatan
                    </button>
                    <button type="button" wire:click="$set('gradeTab', 'sidang')" class="px-4 py-2 text-xs font-bold border-b-2 cursor-pointer {{ $gradeTab === 'sidang' ? 'border-primary text-primary' : 'border-transparent text-text-secondary' }}">
                        2. Penilaian Sidang (4 Komponen / 13 Aspek 0–100)
                    </button>
                </div>

                <div class="p-6 overflow-y-auto flex-1 space-y-4">
                    @if($gradeTab === 'dudi')
                        @foreach($tpRows as $idx => $row)
                            <div class="p-4 rounded-xl border border-border space-y-2">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <span class="px-1.5 py-0.5 rounded bg-primary/10 text-primary font-bold text-[10px]">{{ $row['kode'] }}</span>
                                        <span class="text-[11px] text-text-secondary ml-1">{{ $row['elemen_label'] }}</span>
                                        <div class="font-semibold mt-1">{{ $row['tp_text'] }}</div>
                                    </div>
                                    <div class="w-28 shrink-0">
                                        <label class="block text-[10px] font-bold text-text-secondary mb-0.5">Skor (0–100)</label>
                                        <input type="number" step="0.5" min="0" max="100" wire:model.live="tpRows.{{ $idx }}.skor" class="w-full rounded-lg border-border bg-surface text-text-main text-xs font-mono text-center">
                                    </div>
                                </div>
                                <input type="text" wire:model="tpRows.{{ $idx }}.deskripsi" placeholder="Deskripsi otomatis akan diisi jika dikosongkan..." class="w-full rounded-lg border-border bg-surface text-text-main text-[11px]">
                            </div>
                        @endforeach

                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Sakit (hari)</label>
                                <input type="number" min="0" wire:model="formSakit" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Izin (hari)</label>
                                <input type="number" min="0" wire:model="formIzin" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Tanpa Keterangan (hari)</label>
                                <input type="number" min="0" wire:model="formAlpa" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold text-text-secondary mb-1">Catatan Proses / Tambahan dari Instruktur</label>
                            <textarea wire:model="formCatatanInstruktur" rows="2" class="w-full rounded-xl border-border bg-surface text-text-main text-xs"></textarea>
                        </div>
                        <div>
                            <label class="block font-semibold text-text-secondary mb-1">Deskripsi Manual Rapor Pemerintah (opsional)</label>
                            <textarea wire:model="formDeskripsiManual" rows="2" placeholder="Kosongkan untuk narasi otomatis dari TP tertinggi & terendah" class="w-full rounded-xl border-border bg-surface text-text-main text-xs"></textarea>
                        </div>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-xl border border-border bg-surface-hover/40">
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Penguji 1</label>
                                <select wire:model="penguji1Id" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                    <option value="">-- Manual --</option>
                                    @foreach($pegawais as $pg)
                                        <option value="{{ $pg->id }}">{{ $pg->nama_gelar }}</option>
                                    @endforeach
                                </select>
                                @if(!$penguji1Id)
                                    <input type="text" wire:model="penguji1Nama" placeholder="Nama penguji 1" class="mt-1 w-full rounded-lg border-border bg-surface text-text-main text-[11px]">
                                @endif
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Penguji 2 (Opsional)</label>
                                <select wire:model="penguji2Id" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                                    <option value="">-- Kosong / Manual --</option>
                                    @foreach($pegawais as $pg)
                                        <option value="{{ $pg->id }}">{{ $pg->nama_gelar }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-text-secondary mb-1">Tanggal Sidang</label>
                                <input type="date" wire:model="tanggalSidang" class="w-full rounded-xl border-border bg-surface text-text-main text-xs">
                            </div>
                        </div>

                        @foreach($rubricComponents as $comp)
                            <div class="rounded-xl border border-border overflow-hidden">
                                <div class="px-4 py-2.5 bg-surface-hover/70 border-b border-border flex items-center justify-between">
                                    <span class="font-bold">{{ $comp['label'] }}</span>
                                    <span class="font-mono text-[11px]">
                                        Rata-rata Komponen: <strong class="text-primary">{{ $preview['sidang_calc'][$comp['nilai_field']] !== null ? number_format($preview['sidang_calc'][$comp['nilai_field']], 2) : '-' }}</strong>
                                    </span>
                                </div>
                                <div class="divide-y divide-border">
                                    @foreach($comp['aspects'] as $field => $asp)
                                        <div class="p-3 space-y-1.5">
                                            <div class="flex items-center justify-between gap-3">
                                                <div class="font-semibold text-[11px]">{{ $asp['label'] }}</div>
                                                <div class="w-28 shrink-0">
                                                    <input type="number" step="0.5" min="0" max="100"
                                                           wire:model.live="rubricScores.{{ $field }}"
                                                           placeholder="0–100"
                                                           class="w-full rounded-lg border-border bg-surface text-text-main text-xs font-mono text-center">
                                                </div>
                                            </div>
                                            <div class="grid grid-cols-2 lg:grid-cols-4 gap-1.5 text-[10px] text-text-secondary">
                                                @foreach([4, 3, 2, 1] as $lvl)
                                                    <div class="px-2 py-1 rounded bg-surface-hover/60 border border-border/60">
                                                        <span class="font-bold">{{ $lvl }}:</span> {{ $asp['levels'][$lvl] }}
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div>
                            <label class="block font-semibold text-text-secondary mb-1">Catatan Sidang (Opsional)</label>
                            <textarea wire:model="catatanSidang" rows="2" class="w-full rounded-xl border-border bg-surface text-text-main text-xs"></textarea>
                        </div>
                    @endif
                </div>

                <div class="px-6 py-3 border-t border-border bg-surface-hover/40 flex justify-end gap-2">
                    <button type="button" wire:click="$set('showGradeModal', false)" class="px-4 py-2 rounded-xl border border-border font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold cursor-pointer">Simpan Nilai PKL</button>
                </div>
            </form>
        </div>
    @endif
</div>
