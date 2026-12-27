{{-- $group: one model with its versions in stock, cheapest first. --}}
@php
    $product = $group->cheapest;
    $category = config('comparator.categories.'.$product->category);
    $many = $group->versions > 1;
    $store = config('comparator.stores.'.$product->best_store);
    $specs = collect($category['facets'])->except(['model', 'family', 'capacity', 'watts', 'type'])->map(fn ($label, $facet) => $product->specs[$facet] ?? null)->filter()->take(2);
@endphp
<article class="panel group relative flex flex-col overflow-hidden transition-colors hover:border-brand/60">
    <div class="relative aspect-[4/3] shrink-0 overflow-hidden bg-white">
        @if ($group->image)<img src="{{ $group->image }}" alt="" loading="lazy" referrerpolicy="no-referrer" data-fallback class="absolute inset-0 size-full object-contain p-4">@endif
    </div>
    <div class="flex flex-1 flex-col gap-2 p-3 sm:p-4">
        <h3 class="line-clamp-3 font-display text-sm font-semibold leading-snug sm:text-base">
            <a class="after:absolute after:inset-0" href="{{ $many ? route('site.model', [$category['slug'], $product->model_slug]) : route('site.product', $product) }}">{{ $many ? $product->model : $product->title }}</a>
        </h3>
        <p class="flex flex-wrap gap-1.5">@foreach ($specs as $spec)<span class="chip">{{ $spec }}</span>@endforeach</p>
        <div class="mt-auto pt-1">
            <p class="text-xs text-soft">{{ $many ? 'A partir de' : 'À vista' }}</p>
            <p class="price text-lg text-brand sm:text-xl">{{ \App\Support\Brl::format($product->best_price) }}</p>
            <p class="text-xs text-soft">na {{ $store['name'] ?? 'loja' }}</p>
        </div>
    </div>
    <p class="flex items-center justify-between bg-brand-dim px-3 py-2.5 text-sm font-semibold text-brand sm:px-4">{{ $many ? 'Ver '.$group->versions.' versões' : 'Ver produto' }} @svg('heroicon-o-chevron-right', 'size-4')</p>
    @include('site.partials.compare')
</article>
