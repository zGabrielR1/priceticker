<?php

// Bounded searches; watch exclusions remove complete PCs and unrelated results.
$sources = [];
foreach (['ssd' => 'ssd sata', 'processor' => 'processador', 'ram' => 'memoria ram'] as $category => $term) {
    $sources['ibyte-'.$category] = [
        'name' => 'Ibyte '.strtoupper($category),
        'driver' => 'vtex',
        'origin' => 'https://www.ibyte.com.br',
        'endpoint' => 'https://www.ibyte.com.br/api/catalog_system/pub/products/search?ft='.rawurlencode($term).'&_from=0&_to=9',
        'interval_seconds' => 300,
    ];
}

return $sources;
