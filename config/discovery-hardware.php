<?php

// Hardware catalogs of retailers that answer an identified client. Each source is one
// bounded search: `pages` limits how far it reads. discovery:poll fills in {page}, {from}
// and {to}. HardwareClassifier drops results that are not the real component.
//
// The order matters after a cold start: every store is read once before the next category.
// `kabum` is the listing path and how many pages of 100 to read. `americanas` is the
// Americanas category; its text search returns whole computers.
$categories = [
    'gpu' => ['kabum' => ['placa-de-video-vga', 5], 'term' => 'placa de video', 'americanas' => 1875],
    'processor' => ['kabum' => ['processadores', 6], 'term' => 'processador', 'americanas' => 1877],
    'motherboard' => ['kabum' => ['placas-mae', 7], 'term' => 'placa mae'],
    'ram' => ['kabum' => ['memoria-ram', 9], 'term' => 'memoria ram', 'americanas' => 1868],
    'ssd' => ['kabum' => ['ssd-2-5', 8], 'term' => 'ssd', 'americanas' => 1878],
    'hdd' => ['kabum' => ['disco-rigido-hd', 6], 'term' => 'hd interno'],
    'psu' => ['kabum' => ['fontes', 7], 'term' => 'fonte atx', 'americanas' => 1863],
];
// Pages of 50 products. The newer stores are asked only for products in stock, in pages
// of 25 because their answers are large, and their silence is not an outage.
$vtex = [
    'waz' => ['Waz', 'https://www.waz.com.br', 3],
    'ibyte' => ['Ibyte', 'https://www.ibyte.com.br', 1],
    'webcontinental' => ['Webcontinental', 'https://www.webcontinental.com.br', 8, 'optional' => true],
    'infostore' => ['Infostore', 'https://www.infostore.com.br', 2, 'optional' => true],
    'americanas' => ['Americanas', 'https://www.americanas.com.br', 1, 'optional' => true],
];
$inStock = '&fq=isAvailablePerSalesChannel_1:1';
// Category pages of Oficina dos Bits. They list what is in stock first, 100 to a page.
$oficina = [
    'gpu' => 'hardware-placa-de-video', 'processor' => 'hardware-processador',
    'motherboard' => 'hardware-placa-mae', 'ram' => 'hardware-memoria',
    'ssd' => 'armazenamento-ssd', 'hdd' => 'armazenamento-hd-disco-rigido', 'psu' => 'hardware-fonte',
];
$kabumApi = 'https://servicespub.prod.api.aws.grupokabum.com.br/catalog/v2';

$sources = [];
foreach ($categories as $key => $search) {
    // Hard disks are read on their own and listed with the SSDs.
    $category = $key === 'hdd' ? 'ssd' : $key;
    [$path, $pages] = $search['kabum'];
    $sources['kabum-'.$key] = [
        'name' => 'KaBuM! '.strtoupper($key), 'store' => 'kabum', 'category' => $category,
        'driver' => 'kabum',
        'origin' => 'https://www.kabum.com.br',
        'endpoint' => $kabumApi.'/products-by-category/hardware/'.$path.'?page_number={page}&page_size=100&sort=most_searched',
        'product_endpoint' => $kabumApi.'/products/{id}',
        'pages' => $pages, 'page_size' => 100,
        'interval_seconds' => 1800,
        // KaBuM refuses the hosted server. This works from other networks only.
        'optional' => true,
    ];
    $sources['oficinadosbits-'.$key] = [
        'name' => 'Oficina dos Bits '.strtoupper($key), 'store' => 'oficinadosbits', 'category' => $category,
        'driver' => 'shoppub',
        'origin' => 'https://www.oficinadosbits.com.br',
        'endpoint' => 'https://www.oficinadosbits.com.br/categoria/'.$oficina[$key].'/',
        'interval_seconds' => 1800,
        'optional' => true,
    ];
    foreach ($vtex as $store => $definition) {
        [$name, $origin, $vtexPages] = $definition;
        $optional = $definition['optional'] ?? false;
        if ($store === 'americanas' && ! isset($search['americanas'])) {
            continue;
        }
        $query = $store === 'americanas'
            ? 'fq=C:/1848/1850/'.$search['americanas'].'/'
            : 'ft='.rawurlencode($search['term']);
        $sources[$store.'-'.$key] = [
            'name' => $name.' '.strtoupper($key), 'store' => $store, 'category' => $category,
            'driver' => 'vtex',
            'origin' => $origin,
            'endpoint' => $origin.'/api/catalog_system/pub/products/search?'.$query.($optional ? $inStock : '').'&_from={from}&_to={to}',
            'product_endpoint' => $origin.'/api/catalog_system/pub/products/search{path}',
            'pages' => $vtexPages, 'page_size' => $optional ? 25 : 50,
            'interval_seconds' => 1800,
            'optional' => $optional,
        ];
    }
}

// Product files from Awin, for stores that accepted this account as an affiliate. Each
// variable holds the whole address that Create-a-Feed generates, which includes a key.
$feeds = [
    'kabum' => ['KaBuM!', 'https://www.kabum.com.br', env('AWIN_FEED_KABUM')],
    'casasbahia' => ['Casas Bahia', 'https://www.casasbahia.com.br', env('AWIN_FEED_CASASBAHIA')],
];
foreach ($feeds as $store => [$name, $origin, $address]) {
    if (! is_string($address) || trim($address) === '') {
        continue;
    }
    // The file replaces direct reading, so a product is not listed twice.
    $sources = array_filter($sources, fn (array $source): bool => $source['store'] !== $store);
    $sources[$store.'-awin'] = [
        'name' => $name.' (Awin)', 'store' => $store, 'driver' => 'awin',
        'origin' => $origin, 'endpoint' => trim($address),
        'interval_seconds' => 3600,
    ];
}

return $sources;
