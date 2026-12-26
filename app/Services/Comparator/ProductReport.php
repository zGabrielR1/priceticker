<?php

namespace App\Services\Comparator;

use App\Models\CatalogProduct;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The price analysis and the history of one product. */
class ProductReport
{
    /**
     * Whether now is a good time to buy, judged only by prices this site observed.
     *
     * @return array{level: string, label: string, text: string}
     */
    public function verdict(CatalogProduct $product): array
    {
        $needed = config()->integer('comparator.alerts.min_history_days');
        if ($product->best_price === null) {
            return ['level' => 'none', 'label' => 'Sem oferta agora', 'text' => 'Nenhuma loja acompanhada tem este produto em estoque.'];
        }
        if ($product->history_days < $needed || ! $product->median_price) {
            return ['level' => 'none', 'label' => 'Histórico em formação',
                'text' => 'Temos '.$product->history_days.' de '.$needed.' dias de preços. A análise aparece quando houver base para comparar.'];
        }
        $difference = ($product->best_price / $product->median_price - 1) * 100;
        $percent = number_format(abs($difference), 0);

        return match (true) {
            $difference <= -config()->integer('comparator.alerts.default_drop_percent') => ['level' => 'great', 'label' => 'Queda forte', 'text' => $percent.'% abaixo do preço mediano dos últimos 30 dias.'],
            $difference <= -5 => ['level' => 'good', 'label' => 'Bom preço', 'text' => $percent.'% abaixo do preço mediano dos últimos 30 dias.'],
            $difference < 5 => ['level' => 'fair', 'label' => 'Preço normal', 'text' => 'Perto do preço mediano dos últimos 30 dias.'],
            default => ['level' => 'bad', 'label' => 'Acima do normal', 'text' => $percent.'% acima do preço mediano dos últimos 30 dias. Vale esperar.'],
        };
    }

    /**
     * The lowest price of each store on each day.
     *
     * @return array{days: array<int, string>, stores: array<string, array{name: string, color: string, prices: array<int, ?float>}>}
     */
    public function history(CatalogProduct $product): array
    {
        $rows = DB::table('discovery_samples as samples')->join('discovery_offers as offers', 'offers.id', '=', 'samples.offer_id')
            ->where('offers.product_id', $product->id)
            ->where('samples.day', '>=', now()->subDays(config()->integer('comparator.history_days'))->toDateString())
            ->groupBy('samples.day', 'offers.store')->orderBy('samples.day')
            ->selectRaw('samples.day as day, offers.store as store, min(samples.price) as price')->get();
        $days = $rows->map(fn (object $row): string => substr((string) $row->day, 0, 10))->unique()->values()->all();
        $stores = [];
        // Config order, so a store keeps its colour on every product.
        foreach (config('comparator.stores') as $key => $store) {
            $prices = $rows->where('store', $key)->mapWithKeys(fn (object $row): array => [substr((string) $row->day, 0, 10) => (float) $row->price]);
            if ($prices->isNotEmpty()) {
                $stores[$key] = $store + ['prices' => array_map(fn (string $day): ?float => $prices->get($day), $days)];
            }
        }

        return ['days' => $days, 'stores' => $stores];
    }

    /** @return Collection<int, stdClass> */
    public function log(CatalogProduct $product): Collection
    {
        return DB::table('price_events')->join('discovery_offers', 'discovery_offers.id', '=', 'price_events.offer_id')
            ->where('price_events.product_id', $product->id)->orderByDesc('price_events.id')->limit(10)
            ->get(['price_events.type', 'price_events.old_price', 'price_events.new_price', 'price_events.created_at', 'discovery_offers.store']);
    }
}
