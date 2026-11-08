<?php

namespace App\Services\Discovery;

use App\Models\Watch;

class DiscountAlertPolicy
{
    public function reason(Watch $watch, array $offer, array $history, string $source): ?string
    {
        $match = app(DealMatcher::class)->reason($watch, $offer, $history, $source);
        if ($match === null || ! config('discovery.alerts.require_discount', true)) {
            return $match;
        }
        $minimumDays = max(7, (int) config('discovery.alerts.minimum_history_days', 7));
        if (count($history) < $minimumDays) {
            return null;
        }
        $minimum = max(20, (float) config('discovery.alerts.minimum_discount_percent', 20), $watch->minPctBelow30d() ?? 0);
        sort($history, SORT_NUMERIC);
        $n = count($history);
        $median = ($history[intdiv($n - 1, 2)] + $history[intdiv($n, 2)]) / 2;
        if ($median <= 0 || (float) $offer['price'] > $median * (1 - $minimum / 100) + 0.000001) {
            return null;
        }

        return sprintf('%.1f%% below the observed 30-day median (%d days); shipping is not included', (1 - $offer['price'] / $median) * 100, $n);
    }
}
