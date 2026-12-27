@php($store = config('comparator.stores.'.$product->best_store))
<article class="panel group relative flex flex-col overflow-hidden transition-colors hover:border-brand/60">
    <div class="relative aspect-[4/3] shrink-0 overflow-hidden bg-white">
        @if ($product->image_url)
            <img src="{{ $product->image_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" data-fallback class="absolute inset-0 size-full object-contain p-4">
        @endif
        @if ($product->hasTrustedDrop())
            <span class="badge absolute bottom-2 left-2 bg-brand-dim text-brand">@svg('heroicon-s-arrow-trending-down', 'size-3.5') {{ number_format($product->drop_percent, 0) }}%</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-2 p-3 sm:p-4">
        <h3 class="line-clamp-3 text-sm font-medium leading-snug"><a href="{{ route('site.product', $product) }}" class="after:absolute after:inset-0">{{ $product->title }}</a></h3>
        <p class="flex items-center gap-1.5 text-xs text-soft">
            <span class="size-2 shrink-0 rounded-full" style="background: {{ $store['color'] ?? '#71717a' }}"></span>
            {{ $store['name'] ?? 'Loja' }}@if ($product->stores_count > 1) e mais {{ $product->stores_count - 1 }} @endif
        </p>
        <div class="mt-auto">
            @if ($product->hasTrustedDrop())
                <p class="text-xs text-soft"><span class="sr-only">Mediana de 30 dias:</span> <s>{{ \App\Support\Brl::format($product->median_price) }}</s></p>
            @endif
            <p class="price text-lg text-brand sm:text-xl">{{ \App\Support\Brl::format($product->best_price) }}</p>
            <p class="text-xs text-soft">à vista @if ($product->storeSpread() >= 1) · {{ \App\Support\Brl::format($product->storeSpread()) }} entre lojas @endif</p>
        </div>
    </div>
    @include('site.partials.compare')
    <div class="absolute right-2 top-2 z-10">@include('site.partials.favorite', ['active' => in_array($product->id, $favoriteIds, true)])</div>
</article>
