<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<title>Rapor Pemerintah - {{ count($studentsData) === 1 ? ($studentsData[0]['siswa']->nama ?? 'Siswa') : 'Kumpulan Rapor' }}</title>
	<style>
		/* Margin kertas: 2 cm (56.69pt) atas/kiri/kanan dan 2.4 cm (68pt) bawah agar tabel tidak terpotong di tepi bawah. Atas = 56.69pt kosong + 75pt ruang kop identitas via page_script. */
		@page { margin: 131.69pt 56.69pt 68pt 56.69pt; }
		body { font-family: 'Times New Roman', Times, serif; font-size: 9.5pt; line-height: 1.4; color: #000; margin: 0; padding: 0; }
		
		.section-heading { font-weight: bold; margin-bottom: 5px; font-size: 9.5pt; page-break-after: avoid; break-after: avoid; }
		.section-keep { page-break-inside: avoid; break-inside: avoid; }
		.data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 9pt; page-break-inside: auto; }
		.data-table thead { display: table-header-group; }
		.data-table tr { page-break-inside: avoid; break-inside: avoid; }
		.data-table tr.group-header-row { page-break-after: avoid; break-after: avoid; }
		.data-table th, .data-table td { border: 1px solid #000; padding: 5px 6px; }
		.data-table th { background-color: #f1f5f9; text-align: center; font-weight: bold; }
		
		.catatan-box { border: 1px solid #000; padding: 10px; min-height: 45px; margin-bottom: 14px; font-size: 9pt; line-height: 1.4; }
		
		.signature-table { width: 100%; margin-top: 25px; text-align: center; border-collapse: collapse; page-break-inside: avoid; font-size: 9pt; }
		.signature-table td { vertical-align: top; }

		.pkl-sheet.pkl-inline { margin-top: -75pt; font-size: 8.6pt; line-height: 1.25; }
		.pkl-title-block { text-align: center; margin-bottom: 8px; }
		.pkl-title-block .t1 { font-size: 11.5pt; font-weight: bold; letter-spacing: 0.3px; }
		.pkl-title-block .t2 { font-size: 10pt; font-weight: bold; margin-top: 1px; }
		.pkl-title-block .t3 { font-size: 8.8pt; margin-top: 1px; }
		.pkl-meta-table { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 8.3pt; }
		.pkl-meta-table td { padding: 1.2px 2px; vertical-align: top; }
		.pkl-section-title { font-weight: bold; font-size: 8.8pt; margin: 7px 0 3px 0; }
		.pkl-data-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 8pt; }
		.pkl-data-table thead { display: table-header-group; }
		.pkl-data-table tr { page-break-inside: avoid; }
		.pkl-data-table th, .pkl-data-table td { border: 1px solid #000; padding: 3px 5px; vertical-align: top; }
		.pkl-data-table th { background-color: #f1f5f9; text-align: center; font-weight: bold; }
		.pkl-catatan-box { border: 1px solid #000; padding: 5px 7px; min-height: 26px; margin-bottom: 6px; font-size: 8pt; }
		.pkl-signature-table { width: 100%; margin-top: 10px; text-align: center; border-collapse: collapse; page-break-inside: avoid; font-size: 8.3pt; }
		.pkl-signature-table td { vertical-align: top; }

		.page-break { page-break-after: always; }
	</style>
</head>
<body>

@php
	$headerMetas = [];
	$ttdKepsekPath = public_path('images/ttd-kepala-sekolah.png');
	$ttdKepsekDataUri = (is_file($ttdKepsekPath) && is_readable($ttdKepsekPath))
		? 'data:image/png;base64,' . base64_encode(file_get_contents($ttdKepsekPath))
		: null;
@endphp
<script type="text/php">
if (isset($pdf)) {
	$GLOBALS['__rapor_pemerintah_page_map'] = [];
}
</script>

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
		$pklPlacements = $data['pklPlacements'] ?? collect();

		$tingkat = $siswa->rombel?->tingkat ?? 'X';
		$isKelasXii = strtoupper((string) $tingkat) === 'XII';
		$secCounter = 1; // Mulai dari B setelah A. Nilai Akademik
		$nextSectionLetter = function () use (&$secCounter) {
			return chr(65 + $secCounter++);
		};
		$fase = in_array($tingkat, ['XI', 'XII']) ? 'F' : 'E';
		$semRaw = strtolower((string) ($semester->semester ?? ''));
		$semLabel = match ($semRaw) {
			'ganjil' => '1 (Ganjil)',
			'genap' => '2 (Genap)',
			default => $semRaw !== '' ? ucfirst($semRaw) : '-',
		};

		$headerMetas[$idx] = [
			'nama' => (string) ($siswa->nama ?? '-'),
			'nis_nisn' => ($siswa->nipd ?? '-') . ' / ' . ($siswa->nisn ?? '-'),
			'sekolah' => 'SMK Wikrama 1 Garut',
			'alamat' => 'Jl Ottista Desa Pasawahan',
			'kelas' => (string) ($siswa->rombel->nama ?? '-'),
			'fase' => (string) $fase,
			'semester' => (string) $semLabel,
			'tahun_ajaran' => (string) ($semester->tahunAjaran?->nama ?? ($semester->tahun_ajaran->nama ?? '-')),
		];
		$attachPklSheets = !empty($includePkl) && ($isKelasXii || $pklPlacements->isNotEmpty());
		$pklSheetsForStudent = $attachPklSheets
			? ($pklPlacements->isNotEmpty()
				? $pklPlacements->map(fn ($pl) => array_merge($data, ['placement' => $pl]))->all()
				: [array_merge($data, ['placement' => null])])
			: [];
		$isLastStudent = $loop->last;
	@endphp

	<div class="{{ (!$isLastStudent || !empty($pklSheetsForStudent)) ? 'page-break' : '' }}">
		<script type="text/php">
		if (isset($pdf)) {
			$GLOBALS['__rapor_pemerintah_page_map'][$pdf->get_page_number()] = {{ (int) $idx }};
		}
		</script>

		<!-- Spacer khusus halaman pertama agar A. Nilai Akademik dimulai di bawah Judul + Identitas -->
		<div style="height: {{ mb_strlen((string) ($siswa->nama ?? '')) > 42 ? '30pt' : '18pt' }};"></div>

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
						<tr class="group-header-row" style="background-color: #f8fafc;">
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
											<span style="color: #94a3b8; font-style: italic;">{{ $row->nilai_akhir === null ? 'Nilai belum lengkap' : 'Belum ada deskripsi' }}</span>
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

		@if($pklPlacements->isNotEmpty())
			<!-- {{ $nextSectionLetter() }}. Praktik Kerja Lapangan -->
			@php $pklHeadingLetter = chr(65 + $secCounter - 1); @endphp
			<div class="section-keep">
				<div class="section-heading">{{ $pklHeadingLetter }}. Praktik Kerja Lapangan</div>
				<table class="data-table">
				<thead>
					<tr>
						<th width="6%">No</th>
						<th width="34%">Mitra DU/DI</th>
						<th width="22%">Lokasi</th>
						<th width="14%">Lamanya</th>
						<th width="24%">Keterangan</th>
					</tr>
				</thead>
				<tbody>
					@foreach($pklPlacements as $idxPkl => $pklItem)
						<tr>
							<td style="text-align: center;">{{ $idxPkl + 1 }}</td>
							<td>{{ $pklItem->dudi?->nama ?? '-' }}</td>
							<td>{{ $pklItem->lokasi_dudi }}</td>
							<td style="text-align: center;">{{ $pklItem->durasi_label }}</td>
							<td>{{ $pklItem->nilaiAkhir?->predikat ? 'Predikat: ' . $pklItem->nilaiAkhir->predikat : ($pklItem->status === 'selesai' ? 'Selesai' : 'Aktif') }}</td>
						</tr>
					@endforeach
				</tbody>
			</table>
			</div>
		@endif

		@if(!$isKelasXii)
			<!-- Ekstrakurikuler (disembunyikan khusus Kelas XII) -->
			<div class="{{ $ekskuls->count() <= 6 ? 'section-keep' : '' }}">
				<div class="section-heading">{{ $nextSectionLetter() }}. Ekstrakurikuler</div>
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
			</div>
		@endif

		<!-- Ketidakhadiran -->
		<div class="section-keep">
			<div class="section-heading">{{ $nextSectionLetter() }}. Ketidakhadiran</div>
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
		</div>

		{{-- Catatan Wali Kelas --}}
		<div class="section-keep">
			<div class="section-heading">{{ $nextSectionLetter() }}. Catatan Wali Kelas</div>
			<div class="catatan-box">
			@php
				$catatanText = trim((string) ($catatan ?? '')) !== ''
					? trim((string) $catatan)
					: app(\App\Modules\Rapor\Services\CatatanWaliKelasGeneratorService::class)->generateFromStudentData($data);
			@endphp
			<div>{!! nl2br(e($catatanText)) !!}</div>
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
		</div>

		<!-- Keputusan Akhir Tahun (Khusus Semester Genap) -->
		@if(isset($semester) && strtolower($semester->semester) === 'genap')
		<div class="section-keep">
		<div class="section-heading">{{ $nextSectionLetter() }}. Keputusan Akhir Tahun Ajaran</div>
		<div class="catatan-box" style="margin-bottom: 14px;">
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
					Pembimbing Siswa<br><br><br><br><br>
					<strong>{{ $siswa->rayon?->nama_pembimbing ?: '............................................' }}</strong>
				</td>
			</tr>
			<tr>
				<td colspan="2" style="text-align: center; vertical-align: top; padding-top: 22px;">
					Mengetahui,<br>
					Kepala Sekolah<br>
					@if($ttdKepsekDataUri)
						<div style="margin: 4pt 0 2pt 0; text-align: center;">
							<img src="{{ $ttdKepsekDataUri }}" alt="Tanda Tangan Kepala Sekolah" style="height: 46pt; width: auto; display: inline-block;">
						</div>
					@else
						<br><br><br><br><br>
					@endif
					<strong>{{ $sekolah->kepala_sekolah_nama ?: ($sekolah->kepala_sekolah ?: '............................................') }}</strong>
				</td>
			</tr>
		</table>
	</div>
	@foreach($pklSheetsForStudent as $pklSheet)
		@include('rapor::pdf._pkl-sheet', [
			'sheet' => $pklSheet,
			'ttdKepsekDataUri' => $ttdKepsekDataUri,
			'inlineInPemerintah' => true,
			'hasPageBreak' => (!$isLastStudent || !$loop->last),
		])
	@endforeach
@endforeach

@php
	$b64HeaderMetas = base64_encode(json_encode($headerMetas, JSON_UNESCAPED_UNICODE) ?: '[]');
@endphp
<script type="text/php">
if (isset($pdf)) {
	$headerMetas = json_decode(base64_decode('{{ $b64HeaderMetas }}'), true) ?: [];
	$pageMap = $GLOBALS['__rapor_pemerintah_page_map'] ?? [1 => 0];
	ksort($pageMap);
	unset($GLOBALS['__rapor_pemerintah_page_map']);

	if (!empty($headerMetas)) {
		$fontBold = $fontMetrics->get_font('Times-Roman', 'bold');
		$pdf->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($headerMetas, $pageMap, $fontBold) {
			$activeIdx = 0;
			foreach ($pageMap as $startPage => $sIdx) {
				if ($pageNumber >= $startPage) {
					$activeIdx = $sIdx;
				}
			}

			$meta = $activeIdx !== null ? ($headerMetas[$activeIdx] ?? null) : null;
			if (!$meta) {
				return;
			}

			$fontSize = 9;
			$color = [0, 0, 0];
			$w = $canvas->get_width();
			// Margin 2 cm (56.69pt) di semua sisi
			$mTop = 56.69;
			$mLeft = 56.69;
			$contentW = $w - $mLeft - 56.69;
			$xRight = $mLeft + 305;

			$namaWords = preg_split('/\s+/', trim((string) $meta['nama'])) ?: ['-'];
			$namaLines = [''];
			foreach ($namaWords as $word) {
				$idxLine = count($namaLines) - 1;
				$candidate = $namaLines[$idxLine] === '' ? $word : $namaLines[$idxLine] . ' ' . $word;
				if ($fontMetrics->get_text_width($candidate, $fontBold, $fontSize) <= 230 || $namaLines[$idxLine] === '') {
					$namaLines[$idxLine] = $candidate;
				} elseif (count($namaLines) < 2) {
					$namaLines[] = $word;
				} else {
					$namaLines[1] .= ' ' . $word;
				}
			}

			$extraY = count($namaLines) > 1 ? 11 : 0;
			$isFirstPageOfStudent = array_key_exists($pageNumber, $pageMap);

			if ($isFirstPageOfStudent) {
				$titleText = 'LAPORAN HASIL BELAJAR';
				$titleW = $fontMetrics->get_text_width($titleText, $fontBold, 13.5);
				$canvas->text($mLeft + ($contentW - $titleW) / 2, $mTop, $titleText, $fontBold, 13.5, $color);
				$baseY = $mTop + 28;
			} else {
				$baseY = $mTop;
			}

			// Baris 1: Nama | Kelas
			$y1 = $baseY;
			$canvas->text($mLeft, $y1, 'Nama', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 56, $y1, ':', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 64, $y1, $namaLines[0], $fontBold, $fontSize, $color);
			if (isset($namaLines[1])) {
				$canvas->text($mLeft + 64, $y1 + 11, $namaLines[1], $fontBold, $fontSize, $color);
			}
			$canvas->text($xRight, $y1, 'Kelas', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 58, $y1, ':', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 65, $y1, (string) $meta['kelas'], $fontBold, $fontSize, $color);

			// Baris 2: NIS/NISN | Fase
			$y2 = $baseY + 14 + $extraY;
			$canvas->text($mLeft, $y2, 'NIS/NISN', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 56, $y2, ':', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 64, $y2, (string) $meta['nis_nisn'], $fontBold, $fontSize, $color);
			$canvas->text($xRight, $y2, 'Fase', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 58, $y2, ':', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 65, $y2, (string) $meta['fase'], $fontBold, $fontSize, $color);

			// Baris 3: Sekolah | Semester
			$y3 = $baseY + 28 + $extraY;
			$canvas->text($mLeft, $y3, 'Sekolah', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 56, $y3, ':', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 64, $y3, (string) $meta['sekolah'], $fontBold, $fontSize, $color);
			$canvas->text($xRight, $y3, 'Semester', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 58, $y3, ':', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 65, $y3, (string) $meta['semester'], $fontBold, $fontSize, $color);

			// Baris 4: Alamat | Tahun Ajaran
			$y4 = $baseY + 42 + $extraY;
			$canvas->text($mLeft, $y4, 'Alamat', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 56, $y4, ':', $fontBold, $fontSize, $color);
			$canvas->text($mLeft + 64, $y4, (string) $meta['alamat'], $fontBold, $fontSize, $color);
			$canvas->text($xRight, $y4, 'Tahun Ajaran', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 58, $y4, ':', $fontBold, $fontSize, $color);
			$canvas->text($xRight + 65, $y4, (string) $meta['tahun_ajaran'], $fontBold, $fontSize, $color);
		});
	}
}
</script>

</body>
</html>
