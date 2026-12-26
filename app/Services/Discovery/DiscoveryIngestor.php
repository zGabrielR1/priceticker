<?php

namespace App\Services\Discovery;

use App\Models\User;
use App\Models\Watch;
use App\Notifications\DiscoveryDealNotification;
use App\Services\Comparator\FavoriteAlerts;
use App\Services\Comparator\ProductCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Stores one catalog snapshot. Rows are written in batches: the hosted database is a
 * network hop away, so a query per offer would take minutes for a full catalog.
 */
class DiscoveryIngestor
{
    private const int BATCH = 100;

    public function __construct(
        private DealMatcher $matcher,
        private DiscountAlertPolicy $policy,
        private ProductCatalog $catalog,
        private FavoriteAlerts $favorites,
    ) {}

    public function ingest(string $source, array $rows, ?CarbonImmutable $observedAt = null): int
    {
        $observedAt = ($observedAt ?? CarbonImmutable::now())->setTimezone(config('app.timezone'));
        if ($observedAt->isBefore(now()->subMinutes(config('discovery.ttl_minutes'))) || $observedAt->isAfter(now()->addSeconds(30))) {
            throw ValidationException::withMessages(['observed_at' => 'Observation must be recent and cannot be in the future.']);
        }
        $definition = config('discovery.sources', [])[$source] ?? [];
        // The first listing wins when a catalog page repeats an SKU.
        $batches = collect($rows)
            ->map(fn (array $row): array => ['identity' => hash('sha256', $source.':'.$row['sku'])] + $row)
            ->unique('identity')->chunk(self::BATCH);
        // A new source would otherwise announce its whole catalog as new products.
        $announceNew = DB::table('discovery_offers')->where('source', $source)->exists();

        $matches = 0;
        $productIds = [];
        foreach ($batches as $batch) {
            $matches += DB::transaction(function () use ($source, $definition, $batch, $observedAt, $announceNew, &$productIds) {
                $offers = $this->storeOffers($source, $definition, $batch, $observedAt, $announceNew);
                if ($offers->isEmpty()) {
                    return 0;
                }
                $productIds = [...$productIds, ...$offers->pluck('product_id')->filter()->all()];

                return $this->matchWatches($source, $offers, $observedAt);
            });
        }

        $productIds = array_values(array_unique($productIds));
        $this->catalog->refresh($productIds);
        $this->favorites->evaluate($productIds);

        return $matches;
    }

    /**
     * Insert or update the offers and record the price of the day.
     *
     * @return Collection<int, stdClass> The offers this snapshot really updated, each with its earlier daily prices.
     */
    private function storeOffers(string $source, array $definition, Collection $batch, CarbonImmutable $observedAt, bool $announceNew): Collection
    {
        $now = now();
        $identities = $batch->pluck('identity')->all();
        $known = DB::table('discovery_offers')->whereIn('identity', $identities)->lockForUpdate()->get()->keyBy('identity');
        // An exact retry or older snapshot cannot rewind the offer or refresh its expiry.
        $batch = $batch->reject(function (array $row) use ($known, $observedAt): bool {
            $offer = $known->get($row['identity']);

            return $offer !== null && CarbonImmutable::parse($offer->source_observed_at ?? $offer->observed_at)->greaterThanOrEqualTo($observedAt);
        });
        if ($batch->isEmpty()) {
            return collect();
        }

        $products = $this->catalog->link($batch->all(), $known, $definition['category'] ?? null);
        DB::table('discovery_offers')->upsert($batch->map(fn (array $row): array => [
            'identity' => $row['identity'], 'source' => $source, 'sku' => $row['sku'],
            'title' => $row['title'], 'url' => $row['url'], 'price' => $row['price'],
            'available' => $row['available'], 'observed_at' => $observedAt,
            'source_observed_at' => $observedAt->format('Y-m-d H:i:s.u'),
            'product_id' => $products[$row['identity']] ?? null,
            'store' => $definition['store'] ?? null,
            'seller' => isset($row['seller']) ? mb_substr((string) $row['seller'], 0, 255) : null,
            'image_url' => $row['image'] ?? null,
            'card_price' => $row['card_price'] ?? null,
            'installments' => isset($row['installments']) ? mb_substr((string) $row['installments'], 0, 80) : null,
            'created_at' => $now, 'updated_at' => $now,
        ])->values()->all(), ['identity'], [
            'title', 'url', 'price', 'available', 'observed_at', 'source_observed_at',
            'product_id', 'store', 'seller', 'image_url', 'card_price', 'installments', 'updated_at',
        ]);

        $offers = DB::table('discovery_offers')->whereIn('identity', $batch->pluck('identity')->all())->orderBy('id')->get();
        $histories = DB::table('discovery_samples')->whereIn('offer_id', $offers->pluck('id'))
            ->where('day', '>=', $observedAt->subDays(30)->toDateString())
            ->where('day', '<', $observedAt->toDateString())->get()->groupBy('offer_id');

        $samples = [];
        $events = [];
        foreach ($offers as $offer) {
            $offer->history = $histories->get($offer->id, collect())->pluck('price')->map(fn ($price): float => (float) $price)->all();
            if (! $offer->available || (float) $offer->price <= 0) {
                continue;
            }
            $samples[] = ['offer_id' => $offer->id, 'day' => $observedAt->toDateString(), 'price' => $offer->price];
            $before = $known->get($offer->identity);
            $change = $before !== null && $before->available ? (float) $offer->price - (float) $before->price : 0.0;
            if ($offer->product_id && (abs($change) >= 0.01 || ($before === null && $announceNew))) {
                $events[] = [
                    'offer_id' => $offer->id, 'product_id' => $offer->product_id,
                    'type' => $before === null ? 'new' : ($change < 0 ? 'drop' : 'rise'),
                    'old_price' => $before?->price, 'new_price' => $offer->price, 'created_at' => $observedAt,
                ];
            }
        }
        DB::table('discovery_samples')->upsert($samples, ['offer_id', 'day'], ['price']);
        DB::table('price_events')->insert($events);

        return $offers;
    }

    private function matchWatches(string $source, Collection $offers, CarbonImmutable $observedAt): int
    {
        $now = now();
        $offerIds = $offers->pluck('id')->all();
        $matched = [];
        $qualified = [];
        foreach (Watch::active()->orderBy('id')->lockForUpdate()->get() as $watch) {
            foreach ($offers as $offer) {
                $row = (array) $offer;
                $reason = $this->matcher->reason($watch, $row, $offer->history, $source);
                if ($reason === null) {
                    continue;
                }
                $matched[$watch->id.':'.$offer->id] = [
                    'watch_id' => $watch->id, 'offer_id' => $offer->id, 'reason' => $reason, 'price' => $offer->price,
                    'expires_at' => $observedAt->addMinutes(config('discovery.ttl_minutes')),
                    'created_at' => $now, 'updated_at' => $now,
                ];
                // Feed matches remain visible during history warm-up; notifications
                // require a verified discount on a currently subscribed watch.
                $alertReason = $this->policy->reason($watch, $row, $offer->history, $source);
                if ($alertReason !== null) {
                    $qualified[] = [$watch, $row, $alertReason];
                }
            }
        }

        $obsolete = DB::table('discovery_matches')->whereIn('offer_id', $offerIds)->get(['id', 'watch_id', 'offer_id'])
            ->reject(fn (object $match): bool => isset($matched[$match->watch_id.':'.$match->offer_id]))->pluck('id');
        if ($obsolete->isNotEmpty()) {
            DB::table('discovery_matches')->whereIn('id', $obsolete)->delete();
        }
        DB::table('discovery_matches')->upsert(array_values($matched), ['watch_id', 'offer_id'], ['reason', 'price', 'expires_at', 'updated_at']);

        $previous = $qualified === [] ? collect() : DB::table('discovery_alert_states')->whereIn('offer_id', $offerIds)->get()
            ->keyBy(fn (object $state): string => $state->watch_id.':'.$state->offer_id);
        foreach ($qualified as [$watch, $row, $reason]) {
            $key = ['watch_id' => $watch->id, 'offer_id' => $row['id']];
            $last = $previous->get($watch->id.':'.$row['id']);
            if (($last && (float) $row['price'] >= (float) $last->price) || $watch->isOnCooldown()) {
                continue;
            }
            $user = $watch->user;
            if ($user instanceof User && array_intersect(['app', 'mail', 'ntfy'], $watch->channels())) {
                $user->notify(new DiscoveryDealNotification($row, $reason, $watch->id, $observedAt->toIso8601String(), $watch->channels()));
                $watch->update(['last_alerted_at' => $now]);
                DB::table('discovery_alert_states')->updateOrInsert($key, ['price' => $row['price'], 'alerted_at' => $now]);
            }
        }

        return count($matched);
    }
}
