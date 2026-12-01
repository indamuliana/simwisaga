<?php

return [
    'name' => 'Kepesantrenan',
    'label' => 'Kepesantrenan',
    'group' => 'KEPESANTRENAN',
    'icon' => 'book-open',
    'order' => 75,
    'menu' => [
        [
            'label' => 'Kamar & Asrama',
            'route' => 'pesantren.kamar',
            'permission' => 'pesantren.kamar.lihat',
        ],
        [
            'label' => 'Input Hafalan',
            'route' => 'pesantren.hafalan',
            'permission' => 'pesantren.hafalan.input',
        ],
        [
            'label' => 'Rekap & Leaderboard',
            'route' => 'pesantren.rekap',
            'permission' => 'pesantren.rekap.lihat',
        ],
        [
            'label' => 'Absensi Kajian',
            'route' => 'pesantren.halaqoh',
            'permission' => 'pesantren.halaqoh.lihat',
        ],
        [
            'label' => 'Absen Sholat',
            'route' => 'pesantren.sholat',
            'permission' => 'pesantren.sholat.lihat',
        ],
    ],
    'permissions' => [
        'pesantren.kamar' => [
            'label' => 'Kamar & Asrama',
            'actions' => ['lihat', 'kelola'],
        ],
        'pesantren.hafalan' => [
            'label' => 'Hafalan Qur\'an',
            'actions' => ['lihat', 'input', 'hapus'],
        ],
        'pesantren.rekap' => [
            'label' => 'Rekap & Leaderboard',
            'actions' => ['lihat', 'export'],
        ],
        'pesantren.halaqoh' => [
            'label' => 'Halaqoh Santri',
            'actions' => ['lihat', 'kelola', 'absen'],
        ],
        'pesantren.sholat' => [
            'label' => 'Absen Sholat',
            'actions' => ['lihat', 'input'],
        ],
    ],
];
