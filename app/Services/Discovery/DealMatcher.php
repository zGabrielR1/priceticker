<?php

namespace App\Services\Discovery;

use App\Models\Watch;

class DealMatcher
{
    public function reason(Watch $watch, array $offer, array $history, string $source): ?string
    {
        if (! $offer['available'] || ! $watch->is_active) {
            return null;
        }
        // A name alone is not an unrestricted watch. Explicit keywords are required.
        $keywords = array_filter((array) $watch->configValue('keywords', []), 'is_string');
        $keywords = array_values(array_filter(array_map('trim', $keywords), fn ($word) => $word !== ''));
        if (! $keywords) {
            return null;
        }
        $matches = array_map(fn ($word) => mb_stripos($offer['title'], $word) !== false, $keywords);
        $all = $watch->configValue('keyword_mode', 'any') === 'all';
        if ($all ? in_array(false, $matches, true) : ! in_array(true, $matches, true)) {
            return null;
        }
        foreach ((array) $watch->configValue('exclude_keywords', []) as $word) {
            if (is_string($word) && trim($word) !== '' && mb_stripos($offer['title'], trim($word)) !== false) {
                return null;
            }
        }
        if ($watch->storeAllowlist() && ! in_array($source, $watch->storeAllowlist(), true)) {
            return null;
        }
        $price = (float) $offer['price'];
        if ($watch->maxPrice() !== null && $price > $watch->maxPrice()) {
            return null;
        }
        // These rules need a separate 90-day/product identity model: fail closed.
        if ($watch->minPctBelow90d() !== null || $watch->recordLowOnly()) {
            return null;
        }
        $minimum = $watch->minPctBelow30d();
        if ($minimum !== null || $watch->maxPrice() === null) {
            // At least seven different days, excluding today; never trust an MSRP.
            if (count($history) < 7) {
                return null;
            }
            sort($history, SORT_NUMERIC);
            $n = count($history);
            $median = ($history[intdiv($n - 1, 2)] + $history[intdiv($n, 2)]) / 2;
            $drop = $median > 0 ? (1 - $price / $median) * 100 : 0;
            if ($drop < max(0.01, $minimum ?? 10)) {
                return null;
            }

            return sprintf('%.1f%% abaixo da mediana observada em 30 dias (%d dias)', $drop, $n);
        }

        return 'Dentro do seu preço desejado; frete não incluído';
    }
}
