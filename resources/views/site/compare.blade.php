@extends('site.layout')
@section('title', 'Comparar produtos')
@section('meta')<meta name="robots" content="noindex">@endsection
@php
    $brl = \App\Support\Brl::format(...);
    $stores = config('comparator.stores');
    // The lowest value of each price row is highlighted, but only when they differ.
    $prices = ['best_price' => 'Menor preço à vista', 'median_price' => 'Mediana de 30 dias', 'lowest_price' => 'Menor já registrado'];
    $rows = $products->isEmpty() ? [] : ['Marca' => $products->map->brand] + collect($category['facets'])->mapWithKeys(fn ($label, $facet) => [$label => $products->map(fn ($product) => $product->specs[$facet] ?? null)])->all();
@endphp
@section('content')
<div class="wrap pt-8">
    <h1 class="heading">Comparar lado a lado</h1>
    @if ($products->count() < 2)
        <div class="panel mt-6 p-8 text-center text-soft">
            <p>Escolha de 2 a {{ \App\Http\Controllers\Site\CatalogController::COMPARE_LIMIT }} produtos da mesma categoria com o botão "Comparar" dos cartões.</p>
            <p class="mt-5 flex flex-wrap justify-center gap-2">@foreach (config('comparator.categories') as $item)<a class="btn" href="{{ route('site.category', $item['slug']) }}">{{ $item['name'] }}</a>@endforeach</p>
        </div>
    @else
        @php($cheapest = $products->whereNotNull('best_price')->sortBy('best_price')->first())
        @if ($cheapest)<p class="mt-2 max-w-3xl text-zinc-300">O mais barato hoje é <strong class="text-ink">{{ $cheapest->title }}</strong>, por <span class="price text-brand">{{ $brl($cheapest->best_price) }}</span>.</p>@endif
        <div class="panel relative mt-6 overflow-x-auto">
            <table class="w-full table-fixed text-left text-sm" style="min-width: {{ 9 + 13 * $products->count() }}rem">
                <thead><tr class="align-top">
                    <th class="w-36 p-4"><span class="sr-only">Característica</span></th>
                    @foreach ($products as $product)
                        <th scope="col" class="p-4 font-normal">
                            <div class="grid h-32 place-items-center rounded-xl bg-white p-3">@if ($product->image_url)<img src="{{ $product->image_url }}" alt="" referrerpolicy="no-referrer" data-fallback class="max-h-26 object-contain">@endif</div>
                            <a class="mt-3 line-clamp-3 font-semibold hover:underline" href="{{ route('site.product', $product) }}">{{ $product->title }}</a>
                            <a class="mt-1 inline-block text-xs text-soft hover:text-ink" href="{{ route('site.compare', ['p' => $products->pluck('slug')->reject(fn ($slug) => $slug === $product->slug)->join(',')]) }}" data-compare-remove="{{ $product->slug }}" aria-label="Remover {{ $product->title }}">Remover</a>
                        </th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @foreach ($prices as $field => $label)
                        @php($values = $products->pluck($field)->filter())
                        <tr><th scope="row" class="p-4 font-medium text-soft">{{ $label }}</th>
                            @foreach ($products as $product)<td @class(['price p-4', 'text-brand' => $product->$field && $values->unique()->count() > 1 && $product->$field === $values->min()])>{{ $product->$field ? $brl($product->$field) : 'N/D' }}</td>@endforeach
                        </tr>
                    @endforeach
                    <tr><th scope="row" class="p-4 font-medium text-soft">Lojas com estoque</th>@foreach ($products as $product)<td class="p-4">{{ $product->best_price ? $product->stores_count.' · melhor na '.($stores[$product->best_store]['name'] ?? 'loja') : 'Sem estoque' }}</td>@endforeach</tr>
                    @foreach ($rows as $label => $values)
                        @continue($values->filter()->isEmpty())
                        <tr><th scope="row" class="p-4 font-medium text-soft">{{ $label }}</th>@foreach ($values as $value)<td class="p-4">{{ $value ?? 'N/D' }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-soft">As especificações vêm do título do anúncio. N/D quer dizer que a loja não informou.</p>
    @endif
</div>
@endsection
