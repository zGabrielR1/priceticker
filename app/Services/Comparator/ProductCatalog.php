<?php

namespace App\Services\Comparator;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Groups store offers into comparable products and keeps their price summary. */
class ProductCatalog
{
    public function __construct(private HardwareClassifier $classifier) {}

    /**
     * Find or create the product of each offer. Offers of two stores share a product
     * only when they carry the same part number or the same barcode.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  Collection<array-key, stdClass>  $known  The stored offers, by identity.
     * @return array<string, int> Offer identity to product ID.
     */
    public function link(array $rows, Collection $known, ?string $expectedCategory): array
    {
        $linked = [];
        $pending = [];
        foreach ($rows as $row) {
            if ($productId = $known->get($row['identity'])?->product_id) {
                $linked[$row['identity']] = (int) $productId;

                continue;
            }
            $category = $this->classifier->category($row['title'], $row['category'] ?? $expectedCategory);
            if ($category === null) {
                continue;
            }
            // A part number the store states is checked like one found in the title.
            $part = $this->classifier->partNumber($row['title']) ?? $this->classifier->partNumber((string) ($row['mpn'] ?? ''));
            $ean = preg_replace('~\D~', '', (string) ($row['ean'] ?? ''));
            $pending[$row['identity']] = $row + [
                'category' => $category,
                'brand_name' => $this->classifier->brand($row['title'], $row['brand'] ?? null),
                'match_key' => $part === null ? null : $category.':'.$part,
                'barcode' => in_array(strlen((string) $ean), [12, 13, 14], true) ? ltrim((string) $ean, '0') : null,
            ];
        }
        if ($pending === []) {
            return $linked;
        }

        $products = DB::table('catalog_products')
            ->whereIn('match_key', array_values(array_filter(array_column($pending, 'match_key'))))
            ->orWhereIn('ean', array_values(array_filter(array_column($pending, 'barcode'))))
            ->get(['id', 'match_key', 'ean', 'category', 'brand']);
        $brands = $products->pluck('brand', 'id')->all();
        $byKey = $products->whereNotNull('match_key')->pluck('id', 'match_key')->all();
        $byEan = $products->whereNotNull('ean')->mapWithKeys(fn (object $product): array => [$product->category.':'.$product->ean => $product->id])->all();

        foreach ($pending as $identity => $row) {
            $eanKey = $row['barcode'] === null ? null : $row['category'].':'.$row['barcode'];
            $id = $byKey[$row['match_key'] ?? ''] ?? $byEan[$eanKey ?? ''] ?? null;
            // Two makers can use the same model name for different products.
            if ($id !== null && isset($brands[$id], $row['brand_name']) && $brands[$id] !== $row['brand_name']) {
                $id = null;
                $row['match_key'] = $eanKey = $row['barcode'] = null;
            }
            if ($id === null) {
                $model = $this->classifier->model($row['title'], $row['category']);
                $id = DB::table('catalog_products')->insertGetId([
                    'slug' => Str::limit(Str::slug($row['title']), 100, '').'-'.substr($identity, 0, 8),
                    'match_key' => $row['match_key'],
                    'title' => $row['title'], 'category' => $row['category'],
                    'model' => $model, 'model_slug' => $model === null ? null : Str::slug($model),
                    'search_text' => self::searchText($row['title'].' '.$row['brand_name']),
                    'brand' => $row['brand_name'],
                    'ean' => $row['barcode'], 'image_url' => $row['image'] ?? null,
                    'specs' => json_encode($this->classifier->specs($row['title'], $row['category']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $brands[$id] = $row['brand_name'];
            }
            if ($row['match_key'] !== null) {
                $byKey[$row['match_key']] = $id;
            }
            if ($eanKey !== null) {
                $byEan[$eanKey] = $id;
            }
            $linked[$identity] = (int) $id;
        }

        return $linked;
    }

    /**
     * Rebuild the price summary from the offers that are still current.
     *
     * @param  array<int, int>  $productIds
     */
    public function refresh(array $productIds): void
    {
        foreach (array_chunk($productIds, 200) as $ids) {
            $offers = $this->currentOffers($ids);
            $histories = $this->dailyPrices($ids, 30);
            $products = DB::table('catalog_products')->whereIn('id', $ids)->get();
            $updates = [];
            foreach ($products as $product) {
                $current = $offers->get($product->id, collect());
                $best = $current->first();
                $history = $histories[$product->id] ?? [];
                $median = self::median($history);
                $price = $best ? (float) $best->price : null;
                $lowest = array_filter([$product->lowest_price === null ? null : (float) $product->lowest_price, $price, ...$history]);
                $updates[] = [
                    'id' => $product->id, 'slug' => $product->slug, 'title' => $product->title, 'category' => $product->category,
                    'search_text' => $product->search_text,
                    'best_price' => $price,
                    'highest_price' => $current->groupBy('store')->map(fn (Collection $store): float => (float) $store->min('price'))->max(),
                    'best_store' => $best?->store,
                    'stores_count' => $current->pluck('store')->unique()->count(),
                    'median_price' => $median,
                    'lowest_price' => $lowest === [] ? null : min($lowest),
                    'history_days' => count($history),
                    'drop_percent' => $price !== null && $median > 0 ? max(0, min(99.9, round((1 - $price / $median) * 100, 1))) : 0,
                    'image_url' => $product->image_url ?? $best?->image_url,
                    'best_checked_at' => $best?->observed_at,
                    'checked_at' => $current->max('observed_at') ?? $product->checked_at,
                    'updated_at' => now(),
                ];
            }
            DB::table('catalog_products')->upsert($updates, ['id'], [
                'best_price', 'highest_price', 'best_store', 'stores_count', 'median_price', 'lowest_price',
                'history_days', 'drop_percent', 'image_url', 'best_checked_at', 'checked_at', 'updated_at',
            ]);
        }
    }

    /** Refresh products whose offers went stale, so an old price does not stay on the site. */
    public function expireStale(): void
    {
        $ids = DB::table('catalog_products')->whereNotNull('best_price')
            ->where('checked_at', '<', now()->subHours(config()->integer('comparator.offer_ttl_hours')))
            ->limit(1000)->pluck('id')->all();
        $this->refresh($ids);
    }

    /**
     * Offers in stock and confirmed recently, cheapest first, by product.
     *
     * @param  array<int, int>  $productIds
     * @return Collection<array-key, Collection<int, stdClass>>
     */
    public function currentOffers(array $productIds): Collection
    {
        return DB::table('discovery_offers')->whereIn('product_id', $productIds)
            ->where('available', true)->where('price', '>', 0)
            ->whereIn('source', array_keys(config('discovery.sources', [])))
            ->where('observed_at', '>=', now()->subHours(config()->integer('comparator.offer_ttl_hours')))
            ->orderBy('price')->orderBy('id')->get()->groupBy('product_id');
    }

    /**
     * The lowest price on each earlier day, over all stores. Today is left out, so a
     * price is never compared with itself.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, array<int, float>>
     */
    public function dailyPrices(array $productIds, int $days): array
    {
        return DB::table('discovery_samples as samples')->join('discovery_offers as offers', 'offers.id', '=', 'samples.offer_id')
            ->whereIn('offers.product_id', $productIds)
            ->where('samples.day', '>=', now()->subDays($days)->toDateString())->where('samples.day', '<', now()->toDateString())
            ->groupBy('offers.product_id', 'samples.day')
            ->selectRaw('offers.product_id as product_id, samples.day as day, min(samples.price) as price')
            ->orderBy('samples.day')->get()->groupBy('product_id')
            ->map(fn (Collection $rows): array => $rows->map(fn (object $row): float => (float) $row->price)->values()->all())->all();
    }

    /** Lower case without accents, plus the same text without spaces so "rtx5070" finds "RTX 5070". */
    public static function searchText(string $text): string
    {
        $plain = Str::lower(Str::ascii($text));

        return $plain.' '.preg_replace('~[^a-z0-9]~', '', $plain);
    }

    /** @param array<int, float> $prices */
    public static function median(array $prices): ?float
    {
        if ($prices === []) {
            return null;
        }
        sort($prices, SORT_NUMERIC);
        $count = count($prices);

        return round(($prices[intdiv($count - 1, 2)] + $prices[intdiv($count, 2)]) / 2, 2);
    }
}
