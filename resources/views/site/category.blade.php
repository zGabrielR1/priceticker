@extends('site.layout')
@section('title', $category['name'])
@section('description', 'Compare preços de '.mb_strtolower($category['name']).' em lojas do Brasil. '.$category['intro'].'.')
@section('meta')<link rel="canonical" href="{{ route('site.category', $category['slug']) }}">@endsection
@section('content')
@php($active = collect($selected)->flatten()->count() + ($min !== null) + ($max !== null))
<div class="wrap pt-6">
    <nav aria-label="Trilha" class="text-sm text-soft"><a class="hover:text-ink" href="{{ route('home') }}">Início</a> / {{ $category['name'] }}</nav>
    <h1 class="heading mt-2">{{ $category['name'] }}</h1>
    <p class="mt-1 text-sm text-soft">{{ $category['intro'] }}</p>

    <form method="get" id="filtros" data-auto-submit></form>
    <div class="mt-6 grid gap-6 lg:grid-cols-[15rem_1fr]">
        <aside aria-label="Filtros">
            <input type="checkbox" id="abrir-filtros" class="peer sr-only" autocomplete="off">
            <label for="abrir-filtros" class="btn w-full cursor-pointer peer-focus-visible:outline-2 lg:hidden">@svg('heroicon-o-funnel', 'size-4') Filtros @if ($active) ({{ $active }}) @endif</label>
            <div class="panel mt-3 hidden divide-y divide-line px-4 peer-checked:block lg:mt-0 lg:block">
                @if ($active)
                    <p class="py-3 text-sm"><a href="{{ route('site.category', $category['slug']) }}" class="text-brand hover:underline">Limpar filtros ({{ $active }})</a></p>
                @endif
                <fieldset class="py-4">
                    <legend class="float-left mb-2 w-full text-sm font-semibold">Preço</legend>
                    <div class="clear-both flex gap-2">
                        <input class="field" form="filtros" type="number" min="0" step="1" name="min" value="{{ $min }}" placeholder="Mín." aria-label="Preço mínimo">
                        <input class="field" form="filtros" type="number" min="0" step="1" name="max" value="{{ $max }}" placeholder="Máx." aria-label="Preço máximo">
                    </div>
                </fieldset>
                @foreach ($labels as $facet => $label)
                    @continue(empty($facets[$facet]))
                    <details class="py-3" @if ($loop->index < 3 || $selected[$facet]) open @endif>
                        <summary class="text-sm font-semibold">{{ $label }}</summary>
                        <div class="mt-2 max-h-56 space-y-1 overflow-y-auto pr-1">
                            @foreach ($facets[$facet] as $value => $count)
                                <label class="flex cursor-pointer items-center gap-2 text-sm text-zinc-300 hover:text-ink">
                                    <input type="checkbox" form="filtros" class="size-4 accent-emerald-500" name="{{ $facet }}[]" value="{{ $value }}" @checked(in_array((string) $value, $selected[$facet], true))>
                                    <span class="flex-1">{{ $facet === 'store' ? config('comparator.stores.'.$value.'.name', $value) : $value }}</span><span class="text-xs text-soft">{{ $count }}</span>
                                </label>
                            @endforeach
                        </div>
                    </details>
                @endforeach
                <noscript><button form="filtros" class="btn btn-brand my-4 w-full">Aplicar</button></noscript>
            </div>
        </aside>
        <div>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                <p class="text-soft" role="status">{{ number_format($products->total(), 0, ',', '.') }} produtos</p>
                <div class="flex gap-2">
                    <select form="filtros" name="ordem" aria-label="Ordenar por" class="field w-auto">@foreach (\App\Services\Comparator\ProductListing::SORTS as $value => $label)<option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>@endforeach</select>
                    <select form="filtros" name="por" aria-label="Produtos por página" class="field w-auto">@foreach (\App\Services\Comparator\ProductListing::PER_PAGE as $value)<option value="{{ $value }}" @selected($perPage === $value)>{{ $value }} por página</option>@endforeach</select>
                </div>
            </div>
            @if ($products->isEmpty())
                <p class="panel p-8 text-center text-soft">Nenhum produto com esses filtros. <a class="text-brand hover:underline" href="{{ route('site.category', $category['slug']) }}">Limpar filtros</a></p>
            @endif
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4">@foreach ($products as $product) @include('site.partials.card') @endforeach</div>
            {{ $products->links('site.partials.pagination') }}
        </div>
    </div>
</div>
@endsection
