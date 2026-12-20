<?php

return [
    'name' => 'Panduan',
    'label' => 'Panduan Aplikasi',
    'group' => 'PENGATURAN',
    'icon' => 'book-open',
    'order' => 99, // Urutan paling bawah di sidebar navigasi
    'menu' => [
        ['label' => 'Buku Panduan SIRAGA', 'route' => 'panduan.index', 'permission' => 'panduan.siraga.lihat'],
        ['label' => 'Rapor Wikrama', 'route' => 'panduan.rapor-wikrama', 'permission' => 'panduan.rapor_wikrama.lihat'],
    ],
    'permissions' => [
        'panduan.siraga' => [
            'label' => 'Buku Panduan SIRAGA',
            'actions' => ['lihat'],
        ],
        'panduan.rapor_wikrama' => [
            'label' => 'Panduan Rapor Wikrama',
            'actions' => ['lihat'],
        ],
    ],
];
