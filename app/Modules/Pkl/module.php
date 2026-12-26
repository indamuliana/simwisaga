<?php

return [
    'name' => 'Pkl',
    'label' => 'Praktik Kerja Lapangan (PKL)',
    'group' => 'KURIKULUM',
    'icon' => 'briefcase',
    'order' => 85,
    'menu' => [
        [
            'label' => 'Periode, DU/DI & TP',
            'route' => 'pkl.master',
            'permission' => 'pkl.lihat',
        ],
        [
            'label' => 'Penempatan Siswa PKL',
            'route' => 'pkl.penempatan',
            'permission' => 'pkl.lihat',
        ],
        [
            'label' => 'Penilaian DUDI & Sidang',
            'route' => 'pkl.penilaian',
            'permission' => 'pkl.lihat',
        ],
    ],
    'permissions' => [
        'pkl' => [
            'label' => 'Praktik Kerja Lapangan (PKL)',
            'group' => 'KURIKULUM',
            'actions' => ['lihat', 'kelola', 'nilai', 'cetak'],
        ],
    ],
];
