<?php

namespace App\Services\Comparator;

use App\Models\CatalogProduct;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Products of different makers grouped by model, such as every RTX 5060 on sale. */
class ModelListing
{
    /** A product whose model is unknown is a group of its own. */
    private const string GROUP = 'coalesce(model_slug, slug)';

    private const array COLUMNS = ['id', 'slug', 'title', 'category', 'brand', 'image_url', 'specs', 'best_price', 'best_store', 'stores_count', 'model', 'model_slug'];

    /**
     * @param  Builder<CatalogProduct>  $products  The products in stock that pass the filters.
     * @return LengthAwarePaginator<int, stdClass>
     */
    public function paginate(Builder $products, string $sort, int $perPage): LengthAwarePaginator
    {
        $page = $this->groups($products, $sort)->paginate($perPage)->withQueryString();

        return $page->setCollection($this->describe($products, $page->getCollection()));
    }

    /**
     * Models with several versions, the ones with most versions first.
     *
     * @param  Builder<CatalogProduct>  $products
     * @return SupportCollection<int, stdClass>
     */
    public function top(Builder $products, int $limit): SupportCollection
    {
        $products = $products->clone()->whereNotNull('model_slug');

        return $this->describe($products, $this->groups($products, 'relevancia')->havingRaw('count(*) > 1')->limit($limit)->get());
    }

    /**
     * What the page of one model says before the list.
     *
     * @return array{name: string, versions: int, brands: int, cheapest: ?CatalogProduct, history: array<string, mixed>, lowest: ?stdClass}|null
     */
    public function summary(string $category, string $slug): ?array
    {
        $name = CatalogProduct::query()->where('category', $category)->where('model_slug', $slug)->value('model');
        if (! is_string($name)) {
            return null;
        }
        $versions = CatalogProduct::query()->where('category', $category)->where('model_slug', $slug)->whereNotNull('best_price')
            ->orderBy('best_price')->orderBy('id')->get(self::COLUMNS);
        $days = DB::table('discovery_samples as samples')->join('discovery_offers as offers', 'offers.id', '=', 'samples.offer_id')
            ->join('catalog_products as products', 'products.id', '=', 'offers.product_id')
            ->where('products.category', $category)->where('products.model_slug', $slug)->where('samples.price', '>', 0)
            ->where('samples.day', '>=', now()->subDays(config()->integer('comparator.history_days'))->toDateString())
            ->groupBy('samples.day')->orderBy('samples.day')
            ->selectRaw('samples.day as day, min(samples.price) as price')->get()
            ->map(fn (object $row): stdClass => (object) ['day' => substr((string) $row->day, 0, 10), 'price' => (float) $row->price]);
        $from = now()->subDays(90)->toDateString();

        return [
            'name' => $name,
            'versions' => $versions->count(),
            'brands' => $versions->pluck('brand')->filter()->unique()->count(),
            'cheapest' => $versions->first(),
            'history' => ['days' => $days->pluck('day')->all(), 'stores' => $days->isEmpty() ? [] : [
                'model' => ['name' => 'Menor preço', 'color' => '#a3e635', 'prices' => $days->pluck('price')->all()],
            ]],
            'lowest' => $days->where('day', '>=', $from)->sortBy('price')->first(),
        ];
    }

    /** @param Builder<CatalogProduct> $products */
    private function groups(Builder $products, string $sort): \Illuminate\Database\Query\Builder
    {
        $groups = $products->clone()->toBase()->groupByRaw(self::GROUP)->selectRaw(
            self::GROUP.' as group_key, count(*) as versions, min(best_price) as price, max(stores_count) as most_stores, max(drop_percent) as top_drop, sum(views) as total_views',
        );
        match ($sort) {
            'menor-preco' => $groups->orderBy('price'),
            'maior-preco' => $groups->orderByDesc('price'),
            'maior-queda' => $groups->orderByDesc('top_drop'),
            'mais-lojas' => $groups->orderByDesc('most_stores'),
            default => $groups->orderByDesc('versions')->orderByDesc('total_views'),
        };

        return $groups->orderBy('group_key');
    }

    /**
     * @param  Builder<CatalogProduct>  $products
     * @param  SupportCollection<int, stdClass>  $groups
     * @return SupportCollection<int, stdClass>
     */
    private function describe(Builder $products, SupportCollection $groups): SupportCollection
    {
        /** @var Collection<int, CatalogProduct> $found */
        $found = $products->clone()->whereIn(DB::raw(self::GROUP), $groups->pluck('group_key')->all())
            ->orderBy('best_price')->orderBy('id')->get(self::COLUMNS);
        $versions = $found->groupBy(fn (CatalogProduct $product): string => $product->model_slug ?? $product->slug);

        // A product can sell out between the two queries.
        return $groups->filter(fn (stdClass $group): bool => $versions->has($group->group_key))->map(function (stdClass $group) use ($versions): stdClass {
            $products = $versions[$group->group_key];

            $card = new stdClass;
            $card->versions = $products->count();
            $card->cheapest = $products->first();
            $card->image = $products->firstWhere(fn (CatalogProduct $product): bool => $product->image_url !== null)?->image_url;
            $card->brands = $products->pluck('brand')->filter()->unique()->values()->all();

            return $card;
        })->values();
    }
}
