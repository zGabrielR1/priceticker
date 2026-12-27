<?php

namespace App\Services\Comparator;

use App\Models\CatalogProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** The product lists of the public pages. */
class ProductListing
{
    public function __construct(private ModelListing $models) {}

    public const array SORTS = [
        'relevancia' => 'Relevância', 'menor-preco' => 'Menor preço', 'maior-preco' => 'Maior preço',
        'maior-queda' => 'Maior queda', 'mais-lojas' => 'Mais lojas',
    ];

    public const array PER_PAGE = [20, 40, 60];

    /**
     * @param  array<string, mixed>  $query  The raw query string.
     * @param  ?string  $model  Only the versions of this model.
     * @return array<string, mixed>
     */
    public function category(string $key, array $query, ?string $model = null): array
    {
        $category = config('comparator.categories.'.$key);
        $view = $query['ver'] ?? null;
        $byModel = $model === null && ($view === 'modelos' || ($view !== 'produtos' && $category['by_model']));
        $term = is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 80) : '';
        $labels = $category['facets'] + ['brand' => 'Marca', 'store' => 'Loja'];
        $selected = [];
        foreach (array_keys($labels) as $facet) {
            $values = array_filter((array) ($query[$facet] ?? []), is_string(...));
            $selected[$facet] = array_slice(array_values(array_unique($values)), 0, 20);
        }
        $min = $this->price($query['min'] ?? null);
        $max = $this->price($query['max'] ?? null);
        $sort = is_string($query['ordem'] ?? null) && isset(self::SORTS[$query['ordem']]) ? $query['ordem'] : ($model === null ? 'relevancia' : 'menor-preco');
        $perPage = in_array((int) (is_scalar($query['por'] ?? null) ? $query['por'] : 0), self::PER_PAGE, true) ? (int) $query['por'] : self::PER_PAGE[0];

        $products = $this->inStock()->where('category', $key)->when($model !== null, fn (Builder $builder) => $builder->where('model_slug', $model));
        if ($term !== '') {
            $this->matching($products, $term);
        }
        foreach (array_filter($selected) as $facet => $values) {
            match ($facet) {
                'brand' => $products->whereIn('brand', $values),
                'store' => $products->whereIn('id', $this->sellersOf($values)),
                default => $products->where(function (Builder $any) use ($facet, $values): void {
                    foreach ($values as $value) {
                        $any->orWhere('specs->'.$facet, $value);
                    }
                }),
            };
        }
        $products->when($min !== null, fn (Builder $builder) => $builder->where('best_price', '>=', $min))
            ->when($max !== null, fn (Builder $builder) => $builder->where('best_price', '<=', $max));
        if (! $byModel) {
            $this->sort($products, $sort);
        }

        return [
            'key' => $key, 'category' => $category, 'labels' => $labels, 'selected' => $selected,
            'facets' => $this->facets($key, array_keys($category['facets']), $model), 'term' => $term, 'byModel' => $byModel,
            'min' => $min, 'max' => $max, 'sort' => $sort, 'perPage' => $perPage,
            'products' => $byModel ? $this->models->paginate($products, $sort, $perPage) : $products->paginate($perPage)->withQueryString(),
        ];
    }

    /** @return Builder<CatalogProduct> */
    public function search(string $term): Builder
    {
        return $this->matching($this->inStock(), $term)->orderByDesc('stores_count')->orderByDesc('views')->orderBy('id');
    }

    /**
     * The models a search finds, when it finds several versions of one.
     *
     * @return SupportCollection<int, stdClass>
     */
    public function searchModels(string $term, int $limit): SupportCollection
    {
        return $this->models->top($this->matching($this->inStock(), $term), $limit);
    }

    /** @return SupportCollection<int, stdClass> */
    public function popularModels(int $limit): SupportCollection
    {
        $categories = array_keys(array_filter(config('comparator.categories'), fn (array $category): bool => $category['by_model']));

        return $this->models->top($this->inStock()->whereIn('category', $categories), $limit);
    }

    /**
     * Products picked for a side by side comparison, in the order they were picked.
     *
     * @param  array<int, string>  $slugs
     * @return Collection<int, CatalogProduct>
     */
    public function picked(array $slugs): Collection
    {
        $products = CatalogProduct::query()->whereIn('slug', $slugs)->get()->sortBy(fn (CatalogProduct $product): int => (int) array_search($product->slug, $slugs, true))->values();

        // Specs of different categories have nothing to compare.
        return $products->where('category', $products->first()?->category)->values();
    }

    /**
     * @param  Builder<CatalogProduct>  $products
     * @return Builder<CatalogProduct>
     */
    private function matching(Builder $products, string $term): Builder
    {
        // Only plain characters stay, so a term cannot carry LIKE wildcards.
        $words = preg_split('~[^a-z0-9./+-]+~', Str::lower(Str::ascii($term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return $products->whereRaw('1 = 0');
        }
        foreach (array_slice($words, 0, 8) as $word) {
            $products->where('search_text', 'like', '%'.$word.'%');
        }

        return $products;
    }

    /**
     * Products far below their own 30-day median, the largest drop first.
     *
     * @return Collection<int, CatalogProduct>
     */
    public function topDrops(int $limit): Collection
    {
        return $this->inStock()->where('drop_percent', '>=', 5)
            ->where('history_days', '>=', config()->integer('comparator.alerts.min_history_days'))
            ->orderByDesc('drop_percent')->limit($limit)->get();
    }

    /**
     * Products where choosing the right store saves the most.
     *
     * @return Collection<int, CatalogProduct>
     */
    public function widestSpread(int $limit): Collection
    {
        return $this->inStock()->where('stores_count', '>', 1)
            ->orderByRaw('(highest_price - best_price) / best_price desc')->limit($limit)->get();
    }

    /** @return Collection<int, CatalogProduct> */
    public function similar(CatalogProduct $product, int $limit): Collection
    {
        $same = array_key_first(array_intersect_key(
            ['model' => 1, 'family' => 1, 'chipset' => 1, 'capacity' => 1, 'watts' => 1], $product->specs ?? []));

        return $this->inStock()->where('category', $product->category)->whereKeyNot($product->id)
            ->when($same !== null, fn (Builder $builder) => $builder->where('specs->'.$same, $product->specs[$same]))
            ->orderByRaw('abs(best_price - ?)', [$product->best_price ?? $product->median_price ?? 0])->limit($limit)->get();
    }

    /** @return SupportCollection<int, stdClass> */
    public function recentEvents(int $limit): SupportCollection
    {
        return DB::table('price_events')->join('catalog_products', 'catalog_products.id', '=', 'price_events.product_id')
            ->join('discovery_offers', 'discovery_offers.id', '=', 'price_events.offer_id')
            ->whereIn('price_events.type', ['drop', 'new'])->whereNotNull('catalog_products.best_price')
            ->orderByDesc('price_events.id')->limit($limit)
            ->get(['price_events.type', 'price_events.old_price', 'price_events.new_price', 'catalog_products.title', 'catalog_products.slug', 'discovery_offers.store']);
    }

    /**
     * The stores with prices on the site right now, not every store that is set up.
     *
     * @return array<int, string>
     */
    public function storeNames(): array
    {
        $active = Cache::store(config()->string('comparator.pages.store'))->remember('site:stores', 600, fn (): array => DB::table('catalog_products')->join('discovery_offers', 'discovery_offers.product_id', '=', 'catalog_products.id')
            ->whereNotNull('catalog_products.best_price')->where('discovery_offers.available', true)
            ->where('discovery_offers.observed_at', '>=', now()->subHours(config()->integer('comparator.offer_ttl_hours')))
            ->distinct()->pluck('discovery_offers.store')->all());

        return array_column(array_intersect_key(config('comparator.stores'), array_flip(array_filter($active))), 'name');
    }

    /** @return Builder<CatalogProduct> */
    private function inStock(): Builder
    {
        return CatalogProduct::query()->whereNotNull('best_price');
    }

    /** @param array<int, string> $stores */
    private function sellersOf(array $stores): QueryBuilder
    {
        return DB::table('discovery_offers')->select('product_id')->whereNotNull('product_id')->whereIn('store', $stores)
            ->where('available', true)->where('observed_at', '>=', now()->subHours(config()->integer('comparator.offer_ttl_hours')));
    }

    /** @param Builder<CatalogProduct> $products */
    private function sort(Builder $products, string $sort): void
    {
        match ($sort) {
            'menor-preco' => $products->orderBy('best_price'),
            'maior-preco' => $products->orderByDesc('best_price'),
            'maior-queda' => $products->orderByDesc('drop_percent'),
            'mais-lojas' => $products->orderByDesc('stores_count'),
            default => $products->orderByDesc('stores_count')->orderByDesc('views'),
        };
        $products->orderBy('id');
    }

    /**
     * The values of each filter and how many products have them.
     *
     * @param  array<int, string>  $specs
     * @return array<string, array<string, int>>
     */
    private function facets(string $key, array $specs, ?string $model): array
    {
        return Cache::store(config()->string('comparator.pages.store'))->remember('site:facets:'.$key.':'.$model, 600, function () use ($key, $specs, $model): array {
            $facets = array_fill_keys([...$specs, 'brand'], []);
            foreach ($this->inStock()->where('category', $key)->when($model !== null, fn (Builder $builder) => $builder->where('model_slug', $model))->get(['brand', 'specs']) as $product) {
                foreach (($product->specs ?? []) + ['brand' => $product->brand] as $facet => $value) {
                    if (isset($facets[$facet]) && filled($value)) {
                        $facets[$facet][$value] = ($facets[$facet][$value] ?? 0) + 1;
                    }
                }
            }
            foreach ($facets as $facet => $values) {
                // Sizes read best in order; names read best with the most common first.
                in_array($facet, ['memory', 'capacity', 'watts', 'ddr'], true)
                    ? uksort($values, fn (int|string $a, int|string $b): int => self::size((string) $a) <=> self::size((string) $b))
                    : arsort($values);
                $facets[$facet] = array_slice($values, 0, 40, true);
            }
            $facets['store'] = DB::table('discovery_offers')->join('catalog_products', 'catalog_products.id', '=', 'discovery_offers.product_id')
                ->where('catalog_products.category', $key)->when($model !== null, fn (QueryBuilder $builder) => $builder->where('catalog_products.model_slug', $model))->where('available', true)->whereNotNull('catalog_products.best_price')
                ->groupBy('store')->selectRaw('store, count(distinct product_id) as total')->orderByDesc('total')->pluck('total', 'store')->map(fn (int|string $total): int => (int) $total)->all();

            // Every version of a model shares some values, and those filter nothing.
            return $model === null ? $facets : array_filter($facets, fn (array $values): bool => count($values) > 1);
        });
    }

    private static function size(string $value): float
    {
        $number = (float) str_replace(',', '.', (string) preg_replace('~[^\d.,]~', '', $value));

        return str_contains($value, 'TB') ? $number * 1000 : $number;
    }

    private function price(mixed $value): ?float
    {
        return is_numeric($value) && $value >= 0 && $value <= 9999999 ? (float) $value : null;
    }
}
