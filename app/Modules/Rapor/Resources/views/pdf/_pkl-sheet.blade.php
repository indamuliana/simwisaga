@php
	$siswa = $sheet['siswa'];
	$semester = $sheet['semester'];
	$sekolah = $sheet['sekolah'];
	$tanggal = $sheet['tanggal'];
	$placement = $sheet['placement'];
	$jurInfo = \App\Modules\Pkl\Support\PklRubricDefinition::resolveProgramAndKonsentrasi($siswa->rombel?->jurusan);
	$tingkat = $siswa->rombel?->tingkat ?? 'XII';
	$fase = in_array($tingkat, ['XI', 'XII']) ? 'F' : 'E';
	$tahunAjaranNama = $semester->tahunAjaran?->nama ?? '-';
	$mulaiStr = $placement?->tanggal_mulai ? \Carbon\Carbon::parse($placement->tanggal_mulai)->translatedFormat('d F Y') : '-';
	$selesaiStr = $placement?->tanggal_selesai ? \Carbon\Carbon::parse($placement->tanggal_selesai)->translatedFormat('d F Y') : '-';
	$na = $placement?->nilaiAkhir;
	$sidang = $placement?->nilaiSidang;
	$bobotDudi = (int) ($placement?->periode?->bobot_dudi ?? 60);
	$bobotSidang = (int) ($placement?->periode?->bobot_sidang ?? 40);
	$nilaiTps = $placement ? $placement->nilaiTps->sortBy(fn($nt) => $nt->tp?->urutan ?? 99)->values() : collect();
@endphp

<div class="pkl-sheet {{ !empty($inlineInPemerintah) ? 'pkl-inline' : '' }} {{ !empty($hasPageBreak) ? 'page-break' : '' }}">
	@if(!empty($inlineInPemerintah))
		<script type="text/php">
		if (isset($pdf)) {
			$GLOBALS['__rapor_pemerintah_page_map'][$pdf->get_page_number()] = null;
		}
		</script>
	@endif
	<div class="pkl-title-block">
		<div class="t1">DAFTAR NILAI PESERTA DIDIK</div>
		<div class="t2">MATA PELAJARAN PRAKTIK KERJA LAPANGAN (PKL)</div>
		<div class="t3">Tahun Pelajaran {{ $tahunAjaranNama }}</div>
	</div>

	<table class="pkl-meta-table">
		<tr>
			<td width="24%">Nama Peserta Didik</td>
			<td width="2%">:</td>
			<td width="74%"><strong>{{ $siswa->nama ?? '-' }}</strong></td>
		</tr>
		<tr>
			<td>NIS / NISN</td>
			<td>:</td>
			<td>{{ $siswa->nipd ?? '-' }} / {{ $siswa->nisn ?? '-' }}</td>
		</tr>
		<tr>
			<td>Kelas / Fase</td>
			<td>:</td>
			<td>{{ $siswa->rombel?->nama ?? '-' }} / Fase {{ $fase }}</td>
		</tr>
		<tr>
			<td>Program Keahlian</td>
			<td>:</td>
			<td>{{ $jurInfo['program'] }}</td>
		</tr>
		<tr>
			<td>Konsentrasi Keahlian</td>
			<td>:</td>
			<td>{{ $jurInfo['konsentrasi'] }}</td>
		</tr>
		<tr>
			<td>Tempat PKL (DUDI)</td>
			<td>:</td>
			<td>
				{{ $placement?->dudi?->nama ?? '-' }}
				@if($placement?->dudi?->kota)
					&mdash; {{ $placement->dudi->kota }}
				@endif
			</td>
		</tr>
		<tr>
			<td>Tanggal PKL</td>
			<td>:</td>
			<td>Mulai: {{ $mulaiStr }} &mdash; Selesai: {{ $selesaiStr }} @if($placement?->durasi_label && $placement->durasi_label !== '-') ({{ $placement->durasi_label }}) @endif</td>
		</tr>
		<tr>
			<td>Nama Instruktur (DUDI)</td>
			<td>:</td>
			<td>{{ $placement?->instruktur_nama ?: '-' }}</td>
		</tr>
		<tr>
			<td>Nama Guru Pembimbing</td>
			<td>:</td>
			<td>{{ $placement?->nama_pembimbing ?? '-' }}</td>
		</tr>
	</table>

	<div class="pkl-section-title">Tabel Penilaian Capaian Pembelajaran PKL</div>
	<table class="pkl-data-table">
		<thead>
			<tr>
				<th width="6%">No</th>
				<th width="36%">Tujuan Pembelajaran (TP)</th>
				<th width="13%">Skor (0&ndash;100)</th>
				<th width="45%">Deskripsi Capaian</th>
			</tr>
		</thead>
		<tbody>
			@forelse($nilaiTps as $idxTp => $nt)
				<tr>
					<td style="text-align: center;">{{ $idxTp + 1 }}</td>
					<td>{{ $nt->tp?->deskripsi ?? '-' }}</td>
					<td style="text-align: center; font-weight: bold; font-size: 9.5pt;">
						{{ $nt->skor !== null ? number_format($nt->skor, 0) : '-' }}
					</td>
					<td>{{ $nt->deskripsi ?: '-' }}</td>
				</tr>
			@empty
				<tr>
					<td colspan="4" style="text-align: center; color: #64748b; font-style: italic; padding: 10px;">
						{{ $placement ? 'Nilai capaian pembelajaran PKL belum diinput.' : 'Data penempatan PKL siswa belum terdaftar pada semester ini.' }}
					</td>
				</tr>
			@endforelse
			@if($nilaiTps->isNotEmpty())
				<tr style="background-color: #f8fafc;">
					<td colspan="2" style="text-align: right; font-weight: bold;">Rata-rata Nilai Lapangan DUDI ({{ $bobotDudi }}%)</td>
					<td style="text-align: center; font-weight: bold;">{{ $na?->nilai_dudi !== null ? number_format($na->nilai_dudi, 2) : '-' }}</td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>

	@if($sidang || $na)
		<div class="pkl-section-title">Ringkasan Penilaian Sidang &amp; Nilai Akhir PKL</div>
		<table class="pkl-data-table">
			<thead>
				<tr>
					<th width="20%">Laporan PKL</th>
					<th width="20%">Presentasi Sidang</th>
					<th width="20%">Sikap &amp; Profesionalisme</th>
					<th width="18%">Tanya Jawab</th>
					<th width="22%">Nilai Sidang ({{ $bobotSidang }}%)</th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td style="text-align: center;">{{ $sidang?->nilai_laporan !== null ? number_format($sidang->nilai_laporan, 2) : '-' }}</td>
					<td style="text-align: center;">{{ $sidang?->nilai_presentasi !== null ? number_format($sidang->nilai_presentasi, 2) : '-' }}</td>
					<td style="text-align: center;">{{ $sidang?->nilai_sikap !== null ? number_format($sidang->nilai_sikap, 2) : '-' }}</td>
					<td style="text-align: center;">{{ $sidang?->nilai_tanya_jawab !== null ? number_format($sidang->nilai_tanya_jawab, 2) : '-' }}</td>
					<td style="text-align: center; font-weight: bold;">{{ $na?->nilai_sidang !== null ? number_format($na->nilai_sidang, 2) : '-' }}</td>
				</tr>
				<tr style="background-color: #f8fafc;">
					<td colspan="4" style="text-align: right; font-weight: bold;">
						Nilai Akhir PKL ({{ $bobotDudi }}% DUDI + {{ $bobotSidang }}% Sidang)
					</td>
					<td style="text-align: center; font-weight: bold; font-size: 10pt;">
						{{ $na?->nilai_akhir !== null ? number_format($na->nilai_akhir, 0) : '-' }}
						@if($na?->predikat && $na->nilai_akhir !== null)
							<span style="font-size: 8.5pt; font-weight: normal;">({{ $na->predikat }})</span>
						@endif
					</td>
				</tr>
			</tbody>
		</table>
	@endif

	<div class="pkl-section-title">Catatan Proses / Tambahan dari Instruktur</div>
	<div class="pkl-catatan-box">
		{!! $placement?->catatan_instruktur ? nl2br(e($placement->catatan_instruktur)) : '<span style="color: #94a3b8; font-style: italic;">-</span>' !!}
	</div>

	<div class="pkl-section-title">Ketidakhadiran Selama PKL</div>
	<table class="pkl-data-table" style="width: 48%;">
		<tr>
			<td width="62%">Sakit</td>
			<td width="38%" style="text-align: center; font-weight: bold;">{{ (int) ($placement?->sakit ?? 0) }} hari</td>
		</tr>
		<tr>
			<td>Izin</td>
			<td style="text-align: center; font-weight: bold;">{{ (int) ($placement?->izin ?? 0) }} hari</td>
		</tr>
		<tr>
			<td>Tanpa Keterangan</td>
			<td style="text-align: center; font-weight: bold;">{{ (int) ($placement?->alpa ?? 0) }} hari</td>
		</tr>
	</table>

	<table class="pkl-signature-table">
		<tr>
			<td style="width: 50%;">
				&nbsp;<br>
				Instruktur (DUDI)<br><br><br><br>
				<strong>{{ $placement?->instruktur_nama ?: '............................................' }}</strong>
			</td>
			<td style="width: 50%;">
				{{ $sekolah->kabupaten ?: 'Garut' }}, {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('d F Y') }}<br>
				Guru Pembimbing<br><br><br><br>
				@php
					$pembimbingTtd = trim((string) ($siswa->rayon?->nama_pembimbing ?? ''));
					if ($pembimbingTtd === '' && $placement && $placement->nama_pembimbing !== '-') {
						$pembimbingTtd = $placement->nama_pembimbing;
					}
				@endphp
				<strong>{{ $pembimbingTtd !== '' ? $pembimbingTtd : '............................................' }}</strong>
			</td>
		</tr>
		<tr>
			<td colspan="2" style="padding-top: 10px;">
				Mengetahui,<br>
				Kepala Sekolah<br>
				@if($ttdKepsekDataUri)
					<div style="margin: 2pt 0 1pt 0; text-align: center;">
						<img src="{{ $ttdKepsekDataUri }}" alt="Tanda Tangan Kepala Sekolah" style="height: 38pt; width: auto; display: inline-block;">
					</div>
				@else
					<br><br><br><br>
				@endif
				<strong>{{ $sekolah->kepala_sekolah_nama ?: ($sekolah->kepala_sekolah ?: '............................................') }}</strong>
			</td>
		</tr>
	</table>
</div>
