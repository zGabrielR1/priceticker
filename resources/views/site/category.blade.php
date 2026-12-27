@extends('site.layout')
@php
    $brl = \App\Support\Brl::format(...);
    $here = $model ? route('site.model', [$category['slug'], $model['slug']]) : route('site.category', $category['slug']);
    $active = collect($selected)->flatten()->count() + ($min !== null) + ($max !== null) + ($term !== '');
    $name = fn (string $facet, string $value): string => $facet === 'store' ? config('comparator.stores.'.$value.'.name', $value) : $value;
    $total = number_format($products->total(), 0, ',', '.');
    $cheapest = $model['cheapest'] ?? null;
    $facts = ! $model ? null : ($cheapest === null ? 'Nenhuma versão em estoque agora.' :
        'Hoje encontramos '.$model['versions'].($model['versions'] === 1 ? ' versão' : ' versões').' à venda'.($model['brands'] > 1 ? ', de '.$model['brands'].' marcas' : '')
        .'. A mais barata está na '.config('comparator.stores.'.$cheapest->best_store.'.name', 'loja').', por '.$brl($cheapest->best_price).'.'
        .($model['lowest'] ? ' O menor preço que registramos em 90 dias foi '.$brl($model['lowest']->price).', em '.\Illuminate\Support\Carbon::parse($model['lowest']->day)->format('d/m/Y').'.' : ''));
@endphp
@section('title', $model ? $model['name'].': preço hoje e versões' : $category['name'])
@section('description', $facts ?? 'Compare preços de '.mb_strtolower($category['name']).' em lojas do Brasil. '.$category['intro'].'.')
@section('meta')<link rel="canonical" href="{{ $here }}">@endsection
@section('content')
<div class="wrap pt-8">
    <nav aria-label="Trilha" class="text-sm text-soft"><a class="hover:text-ink" href="{{ route('home') }}">Início</a> / @if ($model)<a class="hover:text-ink" href="{{ route('site.category', $category['slug']) }}">{{ $category['name'] }}</a> / <span class="text-ink">{{ $model['name'] }}</span>@else<span class="text-ink">{{ $category['name'] }}</span>@endif</nav>
    <h1 class="heading mt-4">{{ $model ? $model['name'].': preço hoje e versões' : 'Comparar preços de '.mb_strtolower($category['name']) }}</h1>
    <p class="mt-2 max-w-3xl text-pretty text-zinc-300">{{ $facts ?? $category['intro'].'. Filtre, compare lado a lado e veja no histórico se o preço de hoje vale a pena.' }}</p>

    <form method="get" action="{{ $here }}" id="filtros" data-filters>
        @if ($byModel !== $category['by_model'] && ! $model)<input type="hidden" name="ver" value="{{ $byModel ? 'modelos' : 'produtos' }}">@endif
        <div class="mt-8 flex flex-wrap items-center gap-3">
            <label class="relative min-w-56 flex-1 sm:max-w-md">
                <span class="sr-only">Buscar nesta lista</span>
                @svg('heroicon-o-magnifying-glass', 'pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-soft')
                <input type="search" name="q" value="{{ $term }}" maxlength="80" placeholder="Buscar nesta lista" class="field pl-9">
            </label>
            @unless ($model)
                <div role="group" aria-label="Como listar" class="flex rounded-xl border border-line bg-surface p-1 text-sm font-medium">
                    @foreach (['modelos' => 'Por modelo', 'produtos' => 'Todos os produtos'] as $value => $label)
                        <a href="{{ request()->fullUrlWithQuery(['ver' => $value, 'page' => null]) }}" @if ($byModel === ($value === 'modelos')) aria-current="true" @endif class="rounded-lg px-3 py-1.5 text-soft hover:text-ink aria-[current]:bg-raised aria-[current]:text-ink">{{ $label }}</a>
                    @endforeach
                </div>
            @endunless
            <select name="ordem" aria-label="Ordenar por" data-submit class="field w-auto sm:ml-auto">@foreach (\App\Services\Comparator\ProductListing::SORTS as $value => $label)<option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>@endforeach</select>
            <select name="por" aria-label="Itens por página" data-submit class="field w-auto">@foreach (\App\Services\Comparator\ProductListing::PER_PAGE as $value)<option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} por página</option>@endforeach</select>
        </div>
        <div class="mt-4 flex flex-wrap gap-2 border-b border-line pb-5">
            <details class="pill" name="filtro">
                <summary @class(['border-brand text-brand' => $min !== null || $max !== null])>Preço @svg('heroicon-o-chevron-down', 'size-4')</summary>
                <div class="pill-menu">
                    <div class="flex gap-2">
                        <input class="field" type="number" min="0" step="1" name="min" value="{{ $min }}" placeholder="Mín." aria-label="Preço mínimo">
                        <input class="field" type="number" min="0" step="1" name="max" value="{{ $max }}" placeholder="Máx." aria-label="Preço máximo">
                    </div>
                    <button class="btn btn-brand mt-3 w-full">Aplicar</button>
                </div>
            </details>
            @foreach ($labels as $facet => $label)
                @continue(empty($facets[$facet]))
                <details class="pill" name="filtro">
                    <summary @class(['border-brand text-brand' => $selected[$facet]])>{{ $label }} @if ($selected[$facet]) ({{ count($selected[$facet]) }}) @endif @svg('heroicon-o-chevron-down', 'size-4')</summary>
                    <div class="pill-menu">
                        <div class="max-h-64 space-y-0.5 overflow-y-auto pr-1">
                            @foreach ($facets[$facet] as $value => $count)
                                <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-raised">
                                    <input type="checkbox" class="size-4 accent-brand" name="{{ $facet }}[]" value="{{ $value }}" @checked(in_array((string) $value, $selected[$facet], true))>
                                    <span class="flex-1">{{ $name($facet, (string) $value) }}</span><span class="text-xs text-soft">{{ $count }}</span>
                                </label>
                            @endforeach
                        </div>
                        <button class="btn btn-brand mt-3 w-full">Aplicar</button>
                    </div>
                </details>
            @endforeach
        </div>
    </form>

    <div class="mb-5 mt-4 flex flex-wrap items-center gap-2 text-sm">
        <p class="mr-2 text-soft" role="status">{{ $total }} {{ $byModel ? ($products->total() === 1 ? 'modelo' : 'modelos') : ($products->total() === 1 ? 'produto' : 'produtos') }}</p>
        @foreach ($selected as $facet => $values)
            @foreach ($values as $value)
                <a class="chip hover:text-ink" aria-label="Remover filtro {{ $name($facet, $value) }}" href="{{ request()->fullUrlWithQuery([$facet => array_values(array_diff($values, [$value])) ?: null, 'page' => null]) }}">{{ $name($facet, $value) }} @svg('heroicon-o-x-mark', 'size-3.5')</a>
            @endforeach
        @endforeach
        @if ($active)<a href="{{ $here }}" class="text-brand hover:underline">Limpar filtros</a>@endif
    </div>

    @if ($products->isEmpty())
        <p class="panel p-8 text-center text-soft">Nada encontrado com esses filtros. <a class="text-brand hover:underline" href="{{ $here }}">Limpar filtros</a></p>
    @endif
    <div class="cards">
        @foreach ($products as $item)
            @if ($byModel) @include('site.partials.model-card', ['group' => $item]) @else @include('site.partials.card', ['product' => $item]) @endif
        @endforeach
    </div>
    {{ $products->links('site.partials.pagination') }}

    @if ($model && count($model['history']['days']) > 1)
        <section class="mt-14">
            <h2 class="heading">Histórico de {{ $model['name'] }}</h2>
            <p class="mt-1 text-sm text-soft">O menor preço do dia entre todas as versões e lojas que acompanhamos.</p>
            @include('site.partials.history', ['history' => $model['history']])
        </section>
    @endif
</div>
@endsection
