<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<title>Rapor Pemerintah - {{ count($studentsData) === 1 ? ($studentsData[0]['siswa']->nama ?? 'Siswa') : 'Kumpulan Rapor' }}</title>
	<style>
		body { font-family: 'Times New Roman', Times, serif; font-size: 9.5pt; line-height: 1.4; color: #000; margin: 0; padding: 0; }
		
		.title { text-align: center; font-size: 13.5pt; font-weight: bold; margin-bottom: 16px; text-transform: uppercase; }
		
		.info-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-weight: bold; font-size: 9pt; }
		.info-table td { padding: 2px; vertical-align: top; }
		
		.data-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 9pt; }
		.data-table thead { display: table-header-group; }
		.data-table tr { page-break-inside: avoid; }
		.data-table th, .data-table td { border: 1px solid #000; padding: 5px 6px; }
		.data-table th { background-color: #f1f5f9; text-align: center; font-weight: bold; }
		
		.catatan-box { border: 1px solid #000; padding: 10px; min-height: 45px; margin-bottom: 16px; font-size: 9pt; line-height: 1.4; }
		
		.signature-table { width: 100%; margin-top: 25px; text-align: center; border-collapse: collapse; page-break-inside: avoid; font-size: 9pt; }
		.signature-table td { vertical-align: top; }

		.page-break { page-break-after: always; }
	</style>
</head>
<body>

@foreach($studentsData as $idx => $data)
	@php
		$siswa = $data['siswa'];
		$semester = $data['semester'];
		$sekolah = $data['sekolah'];
		$tanggal = $data['tanggal'];
		$groupedAcademic = $data['groupedAcademic'];
		$ekskuls = $data['ekskuls'];
		$rekapAbsen = $data['rekapAbsen'];
		$catatan = $data['catatan'];
		$prestasis = $data['prestasis'] ?? collect();

		$tingkat = $siswa->rombel?->tingkat ?? 'X';
		$fase = in_array($tingkat, ['XI', 'XII']) ? 'F' : 'E';
		$semRaw = strtolower((string) ($semester->semester ?? ''));
		$semLabel = match ($semRaw) {
			'ganjil' => '1 (Ganjil)',
			'genap' => '2 (Genap)',
			default => $semRaw !== '' ? ucfirst($semRaw) : '-',
		};
	@endphp

	<div class="{{ !$loop->last ? 'page-break' : '' }}">
		<!-- Judul Resmi Kurikulum Merdeka -->
		<div class="title">LAPORAN HASIL BELAJAR</div>

		<!-- Identitas Siswa -->
		<table class="info-table">
			<tr>
				<td width="14%">Nama</td><td width="2%">:</td><td width="40%">{{ $siswa->nama }}</td>
				<td width="18%">Kelas</td><td width="2%">:</td><td width="24%">{{ $siswa->rombel->nama ?? '-' }}</td>
			</tr>
			<tr>
				<td>NIS/NISN</td><td>:</td><td>{{ $siswa->nipd ?? '-' }} / {{ $siswa->nisn ?? '-' }}</td>
				<td>Fase</td><td>:</td><td>{{ $fase }}</td>
			</tr>
			<tr>
				<td>Sekolah</td><td>:</td><td>SMK Wikrama 1 Garut</td>
				<td>Semester</td><td>:</td><td>{{ $semLabel }}</td>
			</tr>
			<tr>
				<td>Alamat</td><td>:</td><td>Jl Ottista Desa Pasawahan</td>
				<td>Tahun Ajaran</td><td>:</td><td>{{ $semester->tahunAjaran?->nama ?? ($semester->tahun_ajaran->nama ?? '-') }}</td>
			</tr>
		</table>

		<!-- A. Nilai Akademik Standar Pemerintah -->
		<div style="font-weight: bold; margin-bottom: 5px; font-size: 9.5pt;">A. Nilai Akademik</div>
		<table class="data-table">
			<thead>
				<tr>
					<th width="5%">No</th>
					<th width="30%">Mata Pelajaran</th>
					<th width="11%">Nilai Akhir</th>
					<th width="54%">Capaian Kompetensi</th>
				</tr>
			</thead>
			<tbody>
				@if($groupedAcademic->isNotEmpty())
					@foreach($groupedAcademic as $namaKelompok => $items)
						<tr style="background-color: #f8fafc;">
							<td colspan="4" style="font-weight: bold; padding: 4px 6px; font-size: 9pt;">
								{{ $namaKelompok }}
							</td>
						</tr>
						@foreach($items as $idxItem => $row)
							<tr>
								<td style="text-align: center;">{{ $idxItem + 1 }}</td>
								<td style="font-weight: 500;">{{ $row->mapel_nama }}</td>
								<td style="text-align: center; font-weight: bold; font-size: 10pt;">
									{{ $row->nilai_akhir !== null ? number_format($row->nilai_akhir, 0) : '-' }}
								</td>
								<td style="font-size: 8.5pt; line-height: 1.4; color: #1e293b;">
									@if($row->deskripsi_manual)
										{!! nl2br(e($row->deskripsi_manual)) !!}
									@else
										@if(!empty($row->deskripsi_tertinggi))
											<div>{{ $row->deskripsi_tertinggi }}</div>
										@endif
										@if(!empty($row->deskripsi_terendah))
											<div style="margin-top: 4px;">{{ $row->deskripsi_terendah }}</div>
										@endif
										@if(empty($row->deskripsi_tertinggi) && empty($row->deskripsi_terendah))
											<span style="color: #94a3b8; font-style: italic;">Belum ada deskripsi</span>
										@endif
									@endif
								</td>
							</tr>
						@endforeach
					@endforeach
				@else
					<tr>
						<td colspan="4" style="text-align: center; color: #64748b; padding: 14px; font-style: italic;">
							Belum ada data nilai akademik untuk semester ini.
						</td>
					</tr>
				@endif
			</tbody>
		</table>

		<!-- B. Ekstrakurikuler -->
		<div style="font-weight: bold; margin-bottom: 5px; font-size: 9.5pt;">B. Ekstrakurikuler</div>
		<table class="data-table">
			<thead>
				<tr>
					<th width="6%">No</th>
					<th width="44%">Kegiatan Ekstrakurikuler</th>
					<th width="50%">Keterangan / Predikat</th>
				</tr>
			</thead>
			<tbody>
				@forelse($ekskuls as $idxEks => $ekskul)
					<tr>
						<td style="text-align: center;">{{ $idxEks + 1 }}</td>
						<td>{{ $ekskul->ekstrakurikuler->nama ?? '-' }}</td>
						<td>{{ $ekskul->nilai_huruf ? ($ekskul->deskripsi ? $ekskul->nilai_huruf . ' - ' . $ekskul->deskripsi : $ekskul->nilai_huruf) : ($ekskul->deskripsi ?? ($ekskul->predikat ?? ($ekskul->keterangan ?? 'Aktif Mengikuti'))) }}</td>
					</tr>
				@empty
					<tr>
						<td colspan="3" style="text-align: center; color: #94a3b8; font-style: italic; padding: 5px;">
							-
						</td>
					</tr>
				@endforelse
			</tbody>
		</table>

		<!-- C. Ketidakhadiran -->
		<div style="font-weight: bold; margin-bottom: 5px; font-size: 9.5pt;">C. Ketidakhadiran</div>
		<table class="data-table" style="width: 50%;">
			<tr>
				<td width="60%">Sakit (S)</td>
				<td width="40%" style="text-align: center; font-weight: bold;">{{ $rekapAbsen['sakit'] }} hari</td>
			</tr>
			<tr>
				<td>Izin (I)</td>
				<td style="text-align: center; font-weight: bold;">{{ $rekapAbsen['izin'] }} hari</td>
			</tr>
			<tr>
				<td>Tanpa Keterangan (Alpa)</td>
				<td style="text-align: center; font-weight: bold;">{{ $rekapAbsen['alpa'] }} hari</td>
			</tr>
		</table>

		<!-- D. Catatan Wali Kelas -->
		<div style="font-weight: bold; margin-bottom: 5px; font-size: 9.5pt;">D. Catatan Wali Kelas</div>
		<div class="catatan-box">
			<div>{{ $catatan ?: 'Tingkatkan terus semangat belajar dan pertahankan prestasi yang telah diraih.' }}</div>
			@if(!empty($prestasis) && $prestasis->isNotEmpty())
				<div style="margin-top: 6px; border-top: 1px dashed #94a3b8; padding-top: 4px; font-size: 8.5pt;">
					<strong>Prestasi / Penghargaan yang Diraih:</strong>
					<ul style="margin: 3px 0 0 16px; padding: 0;">
						@foreach($prestasis as $p)
							<li>
								{{ $p->nama_prestasi }} &mdash; <strong>{{ $p->peringkat }}</strong> (Tingkat {{ $p->tingkat_label }} &bull; Penyelenggara: {{ $p->penyelenggara_nama }})
							</li>
						@endforeach
					</ul>
				</div>
			@endif
		</div>

		<!-- E. Keputusan Akhir Tahun (Khusus Semester Genap) -->
		@if(isset($semester) && strtolower($semester->semester) === 'genap')
		<div style="font-weight: bold; margin-bottom: 5px; font-size: 9.5pt;">E. Keputusan Akhir Tahun Ajaran</div>
		<div class="catatan-box" style="margin-bottom: 16px;">
			@php
				$riwayat = $siswa->riwayatAkademiks?->first();
				$statusKeputusan = $riwayat?->status_keputusan;
			@endphp

			@if($tingkat === 'XII' || $statusKeputusan === 'lulus' || $siswa->status === 'lulus')
				<p style="margin: 0; font-size: 9.5pt;">
					Berdasarkan hasil pencapaian kompetensi dan kriteria kelulusan satuan pendidikan, peserta didik dinyatakan:
				</p>
				<p style="margin: 8px 0 0 0; font-size: 11pt; font-weight: bold; text-align: center; border: 1px solid #000; padding: 6px; background-color: #f8fafc;">
					{{ ($statusKeputusan === 'tidak_lulus') ? 'TIDAK LULUS' : 'LULUS' }} DARI SATUAN PENDIDIKAN
				</p>
			@else
				@php
					$nextTingkat = ($tingkat === 'X') ? 'XI' : 'XII';
					$isTinggal = ($statusKeputusan === 'tinggal_kelas');
				@endphp
				<p style="margin: 0; font-size: 9.5pt;">
					Berdasarkan kriteria kenaikan kelas tahun ajaran {{ $semester->tahunAjaran?->nama ?? '' }}, peserta didik dinyatakan:
				</p>
				<p style="margin: 8px 0 0 0; font-size: 11pt; font-weight: bold; text-align: center; border: 1px solid #000; padding: 6px; background-color: #f8fafc;">
					@if($isTinggal)
						TINGGAL DI KELAS {{ $tingkat }} ({{ $siswa->rombel?->jurusan?->kode ?? '' }})
					@else
						NAIK KE KELAS {{ $nextTingkat }} ({{ $siswa->rombel?->jurusan?->kode ?? '' }})
					@endif
				</p>
			@endif
		</div>
		@endif

		<!-- Tanda Tangan: 2 Baris -->
		<table class="signature-table">
			<tr>
				<td style="width: 50%; text-align: center; vertical-align: top;">
					&nbsp;<br>
					Orang Tua/Wali<br><br><br><br><br>
					<strong>............................................</strong>
				</td>
				<td style="width: 50%; text-align: center; vertical-align: top;">
					{{ $sekolah->kabupaten ?: 'Garut' }}, {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('d F Y') }}<br>
					Wali Kelas<br><br><br><br><br>
					<strong>{{ $siswa->rombel?->waliKelas?->nama_lengkap ?? ($siswa->rombel?->waliKelas?->name ?? '............................................') }}</strong>
				</td>
			</tr>
			<tr>
				<td colspan="2" style="text-align: center; vertical-align: top; padding-top: 22px;">
					Mengetahui,<br>
					Kepala Sekolah<br><br><br><br><br>
					<strong>{{ $sekolah->kepala_sekolah_nama ?: ($sekolah->kepala_sekolah ?: '............................................') }}</strong>
				</td>
			</tr>
		</table>
	</div>
@endforeach

</body>
</html>
