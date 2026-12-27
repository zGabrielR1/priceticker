<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Models\Favorite;
use App\Services\Comparator\ModelListing;
use App\Services\Comparator\ProductCatalog;
use App\Services\Comparator\ProductListing;
use App\Services\Comparator\ProductReport;
use App\Support\Brl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public const int COMPARE_LIMIT = 4;

    public function __construct(private ProductListing $listing) {}

    public function home(): View
    {
        $data = Cache::store(config()->string('comparator.pages.store'))->remember('site:home', 120, fn (): array => [
            'products' => CatalogProduct::query()->whereNotNull('best_price')->count(),
            'compared' => CatalogProduct::query()->where('stores_count', '>', 1)->count(),
            'changes' => DB::table('price_events')->where('created_at', '>=', now()->subDay())->where('type', '!=', 'new')->count(),
            'counts' => CatalogProduct::query()->whereNotNull('best_price')->groupBy('category')->selectRaw('category, count(*) as total')->pluck('total', 'category')->all(),
        ]);

        return view('site.home', $data + [
            'events' => $this->listing->recentEvents(16),
            'models' => $this->listing->popularModels(8),
            'compare' => $this->listing->widestSpread(4),
            'deals' => $this->listing->topDrops(4),
            'favoriteIds' => $this->favoriteIds(),
        ]);
    }

    public function category(Request $request, string $category): View
    {
        return view('site.category', $this->listing->category($this->categoryKey($category), $request->query()) + ['model' => null, 'favoriteIds' => $this->favoriteIds()]);
    }

    /** Every version of one model, such as all RTX 5060 cards. */
    public function model(Request $request, ModelListing $models, string $category, string $model): View
    {
        $key = $this->categoryKey($category);
        $summary = $models->summary($key, $model);
        abort_if($summary === null, 404);

        return view('site.category', $this->listing->category($key, $request->query(), $model) + ['model' => $summary + ['slug' => $model], 'favoriteIds' => $this->favoriteIds()]);
    }

    public function compare(Request $request): View
    {
        $slugs = $request->query('p', '');
        $products = $this->listing->picked(is_string($slugs) ? array_slice(array_unique(array_filter(explode(',', $slugs))), 0, self::COMPARE_LIMIT) : []);

        return view('site.compare', ['products' => $products, 'category' => config('comparator.categories.'.$products->first()?->category)]);
    }

    public function deals(): View
    {
        return view('site.deals', ['products' => $this->listing->topDrops(60), 'favoriteIds' => $this->favoriteIds()]);
    }

    public function search(Request $request): View
    {
        $term = $this->term($request);

        return view('site.search', [
            'term' => $term,
            'products' => $this->listing->search($term)->paginate(24)->withQueryString(),
            'models' => $request->integer('page', 1) > 1 ? collect() : $this->listing->searchModels($term, 4),
            'favoriteIds' => $this->favoriteIds(),
        ]);
    }

    public function suggest(Request $request): JsonResponse
    {
        $term = $this->term($request);
        $products = mb_strlen($term) < 2 ? collect() : $this->listing->search($term)->limit(8)->get();

        return response()->json($products->map(fn (CatalogProduct $product): array => [
            'title' => $product->title,
            'url' => route('site.product', $product),
            'image' => $product->image_url,
            'price' => Brl::format($product->best_price),
            'category' => config('comparator.categories.'.$product->category.'.name'),
        ]));
    }

    public function product(CatalogProduct $product, ProductCatalog $catalog, ProductReport $report): View
    {
        // No timestamps: a visit is not a price update.
        CatalogProduct::query()->whereKey($product->id)->toBase()->increment('views');

        return view('site.product', [
            'product' => $product,
            'offers' => $catalog->currentOffers([$product->id])->get($product->id, collect()),
            'verdict' => $report->verdict($product),
            'history' => $report->history($product),
            'log' => $report->log($product),
            'similar' => $this->listing->similar($product, 4),
            'favorite' => auth()->check() ? Favorite::query()->where('user_id', auth()->id())->where('product_id', $product->id)->first() : null,
            'favoriteIds' => $this->favoriteIds(),
        ]);
    }

    private function categoryKey(string $slug): string
    {
        $key = collect(config('comparator.categories'))->search(fn (array $item): bool => $item['slug'] === $slug);
        abort_if($key === false, 404);

        return (string) $key;
    }

    private function term(Request $request): string
    {
        $term = $request->query('q', '');

        return is_string($term) ? mb_substr(trim($term), 0, 80) : '';
    }

    /** @return array<int, int> */
    private function favoriteIds(): array
    {
        return auth()->check() ? Favorite::query()->where('user_id', auth()->id())->pluck('product_id')->all() : [];
    }
}
