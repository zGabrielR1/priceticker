@extends('site.layout')

@section('content')
<section class="border-b border-line bg-linear-to-b from-emerald-950/40 to-page">
    <div class="wrap py-12 text-center sm:py-16">
        <h1 class="mx-auto max-w-3xl text-3xl font-extrabold tracking-tight text-balance sm:text-5xl">O menor preço de hardware, com histórico de verdade</h1>
        <p class="mx-auto mt-4 max-w-xl text-soft text-pretty">Compare lojas do Brasil e receba um aviso no celular só quando o preço cair forte.</p>
        <form action="{{ route('site.search') }}" class="mx-auto mt-8 flex max-w-xl gap-2">
            <input type="search" name="q" maxlength="80" required aria-label="Buscar produtos" placeholder="Ex.: RTX 5070, Ryzen 7 7700X" class="field py-3 text-base">
            <button class="btn btn-brand px-5">Buscar</button>
        </form>
        <dl class="mx-auto mt-10 grid max-w-2xl grid-cols-3 gap-3">
            @foreach ([[$products, 'produtos em estoque'], [$compared, 'em mais de uma loja'], [$changes, 'mudanças de preço em 24h']] as [$value, $label])
                <div class="flex flex-col-reverse"><dt class="text-xs text-soft sm:text-sm">{{ $label }}</dt><dd class="text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($value, 0, ',', '.') }}</dd></div>
            @endforeach
        </dl>
    </div>
</section>

@if ($events->count() >= 4)
    <section aria-label="Últimas mudanças de preço" class="overflow-hidden border-b border-line bg-surface py-2.5 text-sm motion-reduce:overflow-x-auto">
        <div class="ticker flex w-max">
            @foreach ([false, true] as $copy)
                <ul class="flex shrink-0 gap-8 pr-8" @if ($copy) aria-hidden="true" @endif>
                    @foreach ($events as $event)
                        <li><a href="{{ route('site.product', $event->slug) }}" @if ($copy) tabindex="-1" @endif class="flex items-center gap-2 hover:underline">
                            <span @class(['badge', 'bg-emerald-950 text-brand' => $event->type === 'drop', 'bg-raised text-soft' => $event->type === 'new'])>{{ $event->type === 'drop' ? 'PREÇO CAIU' : 'NOVO' }}</span>
                            <span class="max-w-64 truncate">{{ $event->title }}</span>
                            <span class="price">{{ \App\Support\Brl::format($event->new_price) }}</span>
                        </a></li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>
@endif

<div class="wrap space-y-14 pt-12">
    <section>
        <h2 class="heading mb-5">Categorias</h2>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
            @foreach (config('comparator.categories') as $id => $category)
                <a href="{{ route('site.category', $category['slug']) }}" class="panel flex flex-col gap-3 p-4 transition-colors hover:border-zinc-500 sm:flex-row sm:p-5">
                    @svg($category['icon'], 'size-7 shrink-0 text-brand')
                    <span><span class="block font-semibold">{{ $category['name'] }}</span><span class="mt-0.5 block text-sm text-soft">{{ $category['intro'] }}</span><span class="mt-2 block text-xs text-soft">{{ $counts[$id] ?? 0 }} produtos</span></span>
                </a>
            @endforeach
        </div>
    </section>

    @if ($deals->isNotEmpty())
        <section>
            <div class="mb-5 flex items-baseline justify-between gap-4"><h2 class="heading">Maiores quedas</h2><a href="{{ route('site.deals') }}" class="text-sm text-brand hover:underline">Ver todas</a></div>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">@foreach ($deals as $product) @include('site.partials.card') @endforeach</div>
        </section>
    @endif

    @if ($compare->isNotEmpty())
        <section>
            <h2 class="heading">Onde comparar rende mais</h2>
            <p class="mb-5 mt-1 text-sm text-soft">O mesmo produto, com a maior diferença entre lojas.</p>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">@foreach ($compare as $product) @include('site.partials.card') @endforeach</div>
        </section>
    @endif

    <section>
        <h2 class="heading mb-5">Guias de compra</h2>
        @include('site.partials.guides', ['guides' => config('guides')])
    </section>
</div>
@endsection
