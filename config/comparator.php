<?php

return [
    'stores' => [
        'kabum' => ['name' => 'KaBuM!', 'color' => '#d95926'],
        'waz' => ['name' => 'Waz', 'color' => '#3987e5'],
        'ibyte' => ['name' => 'Ibyte', 'color' => '#199e70'],
        'webcontinental' => ['name' => 'Webcontinental', 'color' => '#a06ee1'],
        'infostore' => ['name' => 'Infostore', 'color' => '#c79a1c'],
        'americanas' => ['name' => 'Americanas', 'color' => '#d64a73'],
        'casasbahia' => ['name' => 'Casas Bahia', 'color' => '#2bb3c0'],
        'oficinadosbits' => ['name' => 'Oficina dos Bits', 'color' => '#5bb450'],
    ],

    // `facets` are the spec filters of the category page, in display order. With `by_model`
    // the page opens on models (RTX 5060) and each one leads to its versions.
    'categories' => [
        'gpu' => ['slug' => 'placas-de-video', 'by_model' => true, 'name' => 'Placas de Vídeo', 'icon' => 'heroicon-o-tv',
            'intro' => 'GPUs NVIDIA, AMD e Intel para jogar e criar',
            'facets' => ['maker' => 'Ecossistema', 'model' => 'Modelo da GPU', 'memory' => 'Memória VRAM']],
        'processor' => ['slug' => 'processadores', 'by_model' => true, 'name' => 'Processadores', 'icon' => 'heroicon-o-cpu-chip',
            'intro' => 'Intel Core e AMD Ryzen para qualquer orçamento',
            'facets' => ['maker' => 'Ecossistema', 'family' => 'Família', 'socket' => 'Soquete']],
        'motherboard' => ['slug' => 'placas-mae', 'by_model' => false, 'name' => 'Placas-Mãe', 'icon' => 'heroicon-o-squares-2x2',
            'intro' => 'Placas AM4, AM5 e LGA, com DDR4 ou DDR5',
            'facets' => ['socket' => 'Soquete', 'chipset' => 'Chipset', 'ddr' => 'Tipo de memória']],
        'ram' => ['slug' => 'memoria-ram', 'by_model' => false, 'name' => 'Memória RAM', 'icon' => 'heroicon-o-queue-list',
            'intro' => 'Módulos e kits para desktop e notebook',
            'facets' => ['ddr' => 'Tipo de memória', 'capacity' => 'Capacidade', 'use' => 'Uso']],
        'ssd' => ['slug' => 'armazenamento', 'by_model' => false, 'name' => 'Armazenamento', 'icon' => 'heroicon-o-circle-stack',
            'intro' => 'SSDs NVMe e SATA e discos rígidos',
            'facets' => ['type' => 'Tipo', 'capacity' => 'Capacidade']],
        'psu' => ['slug' => 'fontes', 'by_model' => false, 'name' => 'Fontes', 'icon' => 'heroicon-o-bolt',
            'intro' => 'Fontes ATX com e sem certificação 80 Plus',
            'facets' => ['watts' => 'Potência', 'rating' => 'Certificação']],
    ],

    // Pages shown to visitors without a login are kept ready on the local disk.
    'pages' => ['store' => env('SITE_PAGE_STORE', 'file'), 'seconds' => 300],

    // An offer nobody has confirmed for this long no longer counts as a current price.
    'offer_ttl_hours' => 48,
    'history_days' => 180,

    // An alert means a heavy drop, never a routine one or a passing glitch.
    'alerts' => [
        'min_drop_percent' => 15,        // The lowest sensitivity a user can pick.
        'default_drop_percent' => 20,
        'min_history_days' => 7,         // Days of real prices before anything can alert.
        'max_offer_age_minutes' => 120,  // Never alert from a price nobody confirmed lately.
        'confirm_minutes' => 20,         // The drop must survive a later check.
        'repeat_drop_percent' => 5,      // Alert again only when it falls this much further.
        'rearm_days' => 7,               // Or when the price recovered and this long has passed.
    ],
];
