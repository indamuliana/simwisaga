<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<title>Daftar Nilai PKL - {{ count($studentsData) === 1 ? ($studentsData[0]['siswa']->nama ?? 'Siswa') : 'Kumpulan Rapor PKL' }}</title>
	<style>
		/* Margin kertas: 2 cm (56.69pt) di semua 4 sisi */
		@page { margin: 56.69pt; }
		body { font-family: 'Times New Roman', Times, serif; font-size: 8.6pt; line-height: 1.25; color: #000; margin: 0; padding: 0; }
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
	$ttdKepsekPath = public_path('images/ttd-kepala-sekolah.png');
	$ttdKepsekDataUri = (is_file($ttdKepsekPath) && is_readable($ttdKepsekPath))
		? 'data:image/png;base64,' . base64_encode(file_get_contents($ttdKepsekPath))
		: null;
	$sheets = [];
	foreach ($studentsData as $item) {
		$placements = $item['pklPlacements'] ?? collect();
		if ($placements->isNotEmpty()) {
			foreach ($placements as $pl) {
				$sheets[] = array_merge($item, ['placement' => $pl]);
			}
		} else {
			$sheets[] = array_merge($item, ['placement' => null]);
		}
	}
@endphp

@foreach($sheets as $sheet)
	@include('rapor::pdf._pkl-sheet', [
		'sheet' => $sheet,
		'ttdKepsekDataUri' => $ttdKepsekDataUri,
		'inlineInPemerintah' => false,
		'hasPageBreak' => !$loop->last,
	])
@endforeach
</body>
</html>
