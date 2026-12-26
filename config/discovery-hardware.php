<?php

// Hardware catalogs of retailers that answer an identified client. Each source is one
// bounded search: `pages` limits how far it reads. discovery:poll fills in {page}, {from}
// and {to}. HardwareClassifier drops results that are not the real component.
//
// The order matters after a cold start: every store is read once before the next category.
$categories = [
    'gpu' => ['kabum' => ['placa-de-video-vga', 3], 'term' => 'placa de video'],
    'processor' => ['kabum' => ['processadores', 3], 'term' => 'processador'],
    'motherboard' => ['kabum' => ['placas-mae', 3], 'term' => 'placa mae'],
    'ram' => ['kabum' => ['memoria-ram', 3], 'term' => 'memoria ram'],
    'ssd' => ['kabum' => ['ssd-2-5', 3], 'term' => 'ssd'],
    'psu' => ['kabum' => ['fontes', 2], 'term' => 'fonte atx'],
];
$vtex = [
    'waz' => ['Waz', 'https://www.waz.com.br', 3],
    'ibyte' => ['Ibyte', 'https://www.ibyte.com.br', 1],
];
$kabumApi = 'https://servicespub.prod.api.aws.grupokabum.com.br/catalog/v2';

$sources = [];
foreach ($categories as $category => $search) {
    [$path, $pages] = $search['kabum'];
    $sources['kabum-'.$category] = [
        'name' => 'KaBuM! '.strtoupper($category), 'store' => 'kabum', 'category' => $category,
        'driver' => 'kabum',
        'origin' => 'https://www.kabum.com.br',
        'endpoint' => $kabumApi.'/products-by-category/hardware/'.$path.'?page_number={page}&page_size=100&sort=most_searched',
        'product_endpoint' => $kabumApi.'/products/{id}',
        'pages' => $pages, 'page_size' => 100,
        'interval_seconds' => 1800,
    ];
    foreach ($vtex as $store => [$name, $origin, $vtexPages]) {
        $sources[$store.'-'.$category] = [
            'name' => $name.' '.strtoupper($category), 'store' => $store, 'category' => $category,
            'driver' => 'vtex',
            'origin' => $origin,
            'endpoint' => $origin.'/api/catalog_system/pub/products/search?ft='.rawurlencode($search['term']).'&_from={from}&_to={to}',
            'product_endpoint' => $origin.'/api/catalog_system/pub/products/search{path}',
            'pages' => $vtexPages, 'page_size' => 50,
            'interval_seconds' => 1800,
        ];
    }
}

return $sources;
