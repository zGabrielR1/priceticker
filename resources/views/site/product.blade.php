@extends('site.layout')
@section('title', $product->title)
@section('description', $product->title.($product->best_price ? ' a partir de '.\App\Support\Brl::format($product->best_price).' à vista.' : '.').' Compare lojas e veja o histórico de preços.')
@section('meta')<link rel="canonical" href="{{ route('site.product', $product) }}">@endsection
@php
    $key = $product->category;
    $category = config('comparator.categories.'.$key);
    $stores = config('comparator.stores');
    $brl = \App\Support\Brl::format(...);
    $best = $offers->first();
    $tones = ['great' => ['text-brand', 'heroicon-s-arrow-trending-down'], 'good' => ['text-brand', 'heroicon-s-hand-thumb-up'], 'fair' => ['text-zinc-300', 'heroicon-s-minus-circle'], 'bad' => ['text-amber-400', 'heroicon-s-arrow-trending-up'], 'none' => ['text-soft', 'heroicon-s-clock']];
    [$tone, $icon] = $tones[$verdict['level']];
@endphp
@section('content')
<div class="wrap pt-6">
    <nav aria-label="Trilha" class="truncate text-sm text-soft"><a class="hover:text-ink" href="{{ route('home') }}">Início</a> / <a class="hover:text-ink" href="{{ route('site.category', $category['slug']) }}">{{ $category['name'] }}</a> / {{ $product->title }}</nav>

    <div class="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_22rem]">
        <div class="grid grid-cols-1 content-start gap-6 md:grid-cols-[18rem_1fr]">
            <div class="grid aspect-square place-items-center rounded-xl bg-white p-6">
                @if ($product->image_url)<img src="{{ $product->image_url }}" alt="{{ $product->title }}" referrerpolicy="no-referrer" data-fallback class="max-h-full object-contain">@endif
            </div>
            <div>
                <h1 class="break-words text-xl font-bold leading-snug sm:text-2xl">{{ $product->title }}</h1>
                <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    @foreach (array_filter(['Marca' => $product->brand] + collect($category['facets'])->mapWithKeys(fn ($label, $facet) => [$label => $product->specs[$facet] ?? null])->all()) as $label => $value)
                        <div><dt class="text-soft">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <section aria-labelledby="analise" class="panel mt-6 p-4">
                    <h2 id="analise" class="text-sm font-semibold text-soft">Análise do preço</h2>
                    <p class="mt-2 flex items-center gap-2 text-lg font-bold {{ $tone }}">@svg($icon, 'size-5') {{ $verdict['label'] }}</p>
                    <p class="mt-1 text-sm text-zinc-300">{{ $verdict['text'] }}</p>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-soft">Mediana em 30 dias</dt><dd class="price">{{ $brl($product->median_price) }}</dd></div>
                        <div><dt class="text-soft">Menor já registrado</dt><dd class="price">{{ $brl($product->lowest_price) }}</dd></div>
                    </dl>
                </section>
            </div>
        </div>

        <aside class="panel h-fit p-5">
            @if ($best)
                <p class="text-sm text-soft">Melhor preço à vista, na {{ $stores[$best->store]['name'] ?? $best->store }}</p>
                <p class="price mt-1 text-3xl">{{ $brl($best->price) }}</p>
                @if ($best->installments)<p class="mt-1 text-sm text-soft">ou {{ $best->installments }}</p>@endif
                <a href="{{ $best->url }}" target="_blank" rel="noopener nofollow sponsored" class="btn btn-brand mt-4 w-full py-3">Ir para a loja @svg('heroicon-o-arrow-top-right-on-square', 'size-4')</a>
                <p class="mt-2 text-center text-xs text-soft">Visto {{ \Illuminate\Support\Carbon::parse($best->observed_at)->locale('pt_BR')->diffForHumans() }}. Frete não incluído.</p>
            @else
                <p class="font-semibold">Sem estoque nas lojas acompanhadas</p>
                <p class="mt-1 text-sm text-soft">Favorite para acompanhar o produto.</p>
            @endif
            <div class="mt-5 border-t border-line pt-5">
                @if ($favorite)
                    <p class="flex items-center gap-2 text-sm font-semibold">@svg('heroicon-s-bell-alert', 'size-5 text-brand') {{ $favorite->alerts_enabled ? 'Alerta ativo' : 'Alerta pausado' }}</p>
                    <p class="mt-1 text-sm text-soft">Aviso só com {{ $favorite->min_drop_percent }}% ou mais abaixo da mediana de 30 dias, confirmado em duas checagens.</p>
                    <a href="{{ route('site.favorites') }}" class="btn mt-3 w-full">Gerenciar alerta</a>
                @else
                    <form method="post" action="{{ route('site.favorites.store', $product) }}">@csrf<button class="btn w-full">@svg('heroicon-o-bell', 'size-4') Avisar em queda forte</button></form>
                    <p class="mt-2 text-xs text-soft">Pequenas variações não geram aviso.</p>
                @endif
            </div>
        </aside>
    </div>

    @if ($offers->isNotEmpty())
        <section class="mt-12">
            <h2 class="heading mb-4">Comparar lojas</h2>
            <div class="panel relative overflow-x-auto">
                <table class="w-full min-w-[36rem] text-left text-sm">
                    <thead class="border-b border-line text-soft"><tr><th class="px-4 py-3 font-medium">Loja</th><th class="px-4 py-3 font-medium">Vendido por</th><th class="px-4 py-3 text-right font-medium">À vista</th><th class="px-4 py-3 text-right font-medium">Parcelado</th><th class="px-4 py-3"><span class="sr-only">Link</span></th></tr></thead>
                    <tbody class="divide-y divide-line">
                    @foreach ($offers as $offer)
                        <tr>
                            <td class="px-4 py-3 font-medium"><span class="mr-2 inline-block size-2.5 rounded-full" style="background: {{ $stores[$offer->store]['color'] ?? '#71717a' }}"></span>{{ $stores[$offer->store]['name'] ?? $offer->store }}</td>
                            <td class="px-4 py-3 text-soft">{{ $offer->seller ?? '—' }}</td>
                            <td class="price px-4 py-3 text-right">{{ $brl($offer->price) }} @if ($loop->first && $offers->count() > 1)<span class="badge ml-1 bg-emerald-950 text-brand">Menor</span>@else<span class="block text-xs font-normal text-soft">{{ $loop->first ? '' : '+ '.$brl($offer->price - $best->price) }}</span>@endif</td>
                            <td class="px-4 py-3 text-right text-soft">{{ $offer->installments ?? '—' }}</td>
                            <td class="px-4 py-3 text-right"><a class="text-brand hover:underline" href="{{ $offer->url }}" target="_blank" rel="noopener nofollow sponsored" aria-label="Ver na {{ $stores[$offer->store]['name'] ?? $offer->store }}">Ver oferta</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($history['days'] !== [])
        <section class="mt-12">
            <h2 class="heading">Histórico de preços</h2>
            <p class="mt-1 text-sm text-soft">Menor preço à vista por dia em cada loja, registrado por nós.</p>
            <div class="panel mt-4 p-4">
                @if (count($history['stores']) > 1)
                    <ul class="mb-3 flex flex-wrap gap-4 text-sm">@foreach ($history['stores'] as $store)<li class="flex items-center gap-2"><span class="h-0.5 w-4" style="background: {{ $store['color'] }}"></span>{{ $store['name'] }}</li>@endforeach</ul>
                @endif
                <div class="relative h-64 sm:h-72"><canvas id="price-history" role="img" aria-label="Gráfico do preço por dia. Os mesmos dados estão na tabela abaixo."></canvas></div>
                <script type="application/json" id="price-history-data">@json($history)</script>
                <details class="mt-4 text-sm">
                    <summary class="text-soft hover:text-ink">Ver em tabela</summary>
                    <div class="mt-3 max-h-72 overflow-auto"><table class="w-full text-left">
                        <thead class="text-soft"><tr><th class="py-1 font-medium">Dia</th>@foreach ($history['stores'] as $store)<th class="py-1 text-right font-medium">{{ $store['name'] }}</th>@endforeach</tr></thead>
                        <tbody>@foreach (array_reverse($history['days'], true) as $index => $day)<tr class="border-t border-line"><td class="py-1">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m/Y') }}</td>@foreach ($history['stores'] as $store)<td class="py-1 text-right tabular-nums">{{ $brl($store['prices'][$index]) }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                </details>
            </div>
            @if ($log->isNotEmpty())
                <ul class="panel mt-4 divide-y divide-line text-sm">
                    @foreach ($log as $event)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3">
                            <span @class(['badge', 'bg-emerald-950 text-brand' => $event->type === 'drop', 'bg-amber-950 text-amber-400' => $event->type === 'rise', 'bg-raised text-soft' => $event->type === 'new'])>{{ ['drop' => 'Caiu', 'rise' => 'Subiu', 'new' => 'Novo'][$event->type] }}</span>
                            <span>{{ $stores[$event->store]['name'] ?? $event->store }}</span>
                            <span class="tabular-nums text-soft">@if ($event->old_price !== null){{ $brl($event->old_price) }} para @endif<strong class="text-ink">{{ $brl($event->new_price) }}</strong></span>
                            <time class="ml-auto text-xs text-soft" datetime="{{ $event->created_at }}">{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d/m/Y H:i') }}</time>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($similar->isNotEmpty())
        <section class="mt-12">
            <h2 class="heading mb-4">Alternativas parecidas</h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">@foreach ($similar as $item) @include('site.partials.card', ['product' => $item]) @endforeach</div>
        </section>
    @endif
</div>
@endsection
