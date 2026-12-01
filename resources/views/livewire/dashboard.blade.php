<div class="space-y-4">
    <!-- Header Dashboard Compact -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-text-main">Selamat datang, {{ auth()->user()->name }}</h1>
            <p class="text-xs text-text-muted mt-0.5 flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 font-medium text-text-secondary">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    T.A. {{ $tahunAjaranNama }} &bull; Semester {{ $semesterNama }}
                </span>
                <span>&bull;</span>
                <span>Masuk sebagai: <strong class="text-text-main font-semibold">{{ $roles->join(', ') ?: 'Pengguna' }}</strong></span>
            </p>
        </div>
        @hasrole('Siswa')
            <a href="{{ route('portal-siswa.beranda') }}" class="px-3.5 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-xs font-bold shadow-xs transition-all inline-flex items-center gap-1.5 whitespace-nowrap self-start sm:self-auto">
                <span>Masuk ke Portal Siswa &rarr;</span>
            </a>
        @endhasrole
    </div>

    <!-- Split Grid: Kolom Utama (8 Kolom di LG) + Kolom Samping (4 Kolom di LG) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <!-- Kolom Utama (8 Kolom) -->
        <div class="lg:col-span-8 space-y-4">
            @hasanyrole('Super Admin|Kepala Sekolah|Kesiswaan|Kurikulum|Operator|Tata Usaha|Guru')
                @livewire(\App\Core\Livewire\ExecutiveSummaryWidget::class)
            @endhasanyrole

            @if($showHafalanWidget)
                @livewire(\App\Modules\Kepesantrenan\Livewire\WidgetHafalanDashboard::class)
            @endif

            @if($showKeuanganWidget)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-stretch">
                    @livewire(\App\Modules\Keuangan\Livewire\WidgetKeuanganDashboard::class)
                    @livewire(\App\Modules\Prestasi\Livewire\WidgetPrestasiTerbaru::class)
                </div>
            @else
                @livewire(\App\Modules\Prestasi\Livewire\WidgetPrestasiTerbaru::class)
            @endif
        </div>

        <!-- Kolom Samping (4 Kolom) -->
        <div class="lg:col-span-4 space-y-4">
            <!-- 1. Pintasan Cepat Adaptif (Compact 1 Baris per Tombol) -->
            @if(! empty($quickActions))
                <div class="card p-3.5 bg-surface border border-border rounded-xl shadow-xs space-y-2.5">
                    <div class="flex items-center justify-between pb-2 border-b border-border">
                        <h3 class="text-xs sm:text-sm font-bold text-text-main flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                            </svg>
                            Pintasan Cepat
                        </h3>
                        <span class="text-[10px] font-semibold text-text-muted">Sesuai Akses</span>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5">
                        @foreach($quickActions as $action)
                            <a href="{{ $action['url'] }}"
                               title="{{ $action['subtitle'] }}"
                               class="flex items-center gap-2 px-2.5 py-2 rounded-lg border border-border bg-surface-hover/30 hover:bg-surface-hover hover:border-primary/40 transition-all group min-w-0">
                                <span class="w-6 h-6 rounded-md {{ $action['color'] }} flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $action['icon'] }}" />
                                    </svg>
                                </span>
                                <span class="text-[11px] font-bold text-text-main group-hover:text-primary truncate">{{ $action['title'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- 2. Perlu Tindakan / Antrean Verifikasi (Role-Aware, Hanya > 0) -->
            @livewire(\App\Core\Livewire\WidgetAntreanVerifikasi::class)

            <!-- 3. Informasi Ulang Tahun Hari Ini s/d 7 Hari Ke Depan (Semua Akun) -->
            @livewire(\App\Core\Livewire\WidgetUlangTahun::class)

            <!-- 4. Widget Peringatan Alpa (Hanya muncul jika ada siswa mencapai SP) -->
            <livewire:app.modules.absensi.livewire.widget-peringatan-alpa />

            <!-- 5. Widget Agenda Kegiatan Terdekat (3 item) & Info Libur KBM -->
            @livewire(\App\Modules\KalenderPendidikan\Livewire\WidgetUpcomingEvents::class, ['limit' => 3])

            <!-- 6. Pengingat Kontrak GTK Mendekati Berakhir (Pimpinan & TU) -->
            @if($showKontrakGtkWidget)
                @livewire(\App\Modules\Kepegawaian\Livewire\WidgetKontrakGtk::class)
            @endif
        </div>
    </div>
</div>
