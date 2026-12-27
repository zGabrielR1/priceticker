@extends('site.layout')

@section('content')
<section class="border-b border-line">
    <div class="wrap grid items-center gap-10 py-12 sm:py-16 lg:grid-cols-[1.1fr_1fr]">
        <div>
            <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-balance sm:text-5xl">O menor preço de hardware, <span class="text-brand">com histórico de verdade</span></h1>
            <p class="mt-5 max-w-xl text-lg text-soft text-pretty">Compare lojas do Brasil e receba um aviso no celular só quando o preço cair forte.</p>
            <form action="{{ route('site.search') }}" class="mt-8 flex max-w-xl gap-2">
                <input type="search" name="q" maxlength="80" required aria-label="Buscar produtos" placeholder="Ex.: RTX 5070, Ryzen 7 7700X" class="field py-3 text-base">
                <button class="btn btn-brand px-5">Buscar</button>
            </form>
            <dl class="mt-10 grid max-w-xl grid-cols-3 gap-3">
                @foreach ([[$products, 'produtos em estoque'], [$compared, 'em mais de uma loja'], [$changes, 'mudanças de preço em 24h']] as [$value, $label])
                    <div class="flex flex-col-reverse justify-end"><dt class="text-xs text-soft sm:text-sm">{{ $label }}</dt><dd class="font-display text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($value, 0, ',', '.') }}</dd></div>
                @endforeach
            </dl>
        </div>
        <div class="panel p-5 sm:p-6">
            <h2 class="font-display text-lg font-semibold">Como ajudamos você a decidir</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ([
                    ['heroicon-o-bell-alert', 'Alerta de queda forte', 'Aviso no celular só depois de confirmar a queda, sem alarme por centavos.', route('site.favorites')],
                    ['heroicon-o-scale', 'Comparador lado a lado', 'Até '.\App\Http\Controllers\Site\CatalogController::COMPARE_LIMIT.' produtos na mesma tabela, com preço e especificações.', route('site.compare')],
                    ['heroicon-o-chart-bar', 'Histórico real', 'Preços que nós mesmos registramos, não o "de/por" da loja.', route('site.deals')],
                ] as [$icon, $title, $text, $url])
                    <li><a href="{{ $url }}" class="group flex items-center gap-4 py-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-dim text-brand">@svg($icon, 'size-6')</span>
                        <span class="flex-1"><span class="block font-semibold group-hover:text-brand">{{ $title }}</span><span class="block text-sm text-soft">{{ $text }}</span></span>
                        @svg('heroicon-o-arrow-right', 'size-4 text-brand')
                    </a></li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

@if ($events->count() >= 4)
    <section aria-label="Últimas mudanças de preço" class="overflow-hidden border-b border-line bg-surface py-2.5 text-sm motion-reduce:overflow-x-auto">
        <div class="ticker flex w-max">
            @foreach ([false, true] as $copy)
                <ul class="flex shrink-0 gap-8 pr-8" @if ($copy) aria-hidden="true" @endif>
                    @foreach ($events as $event)
                        <li><a href="{{ route('site.product', $event->slug) }}" @if ($copy) tabindex="-1" @endif class="flex items-center gap-2 hover:underline">
                            <span @class(['badge', 'bg-brand-dim text-brand' => $event->type === 'drop', 'bg-raised text-soft' => $event->type === 'new'])>{{ $event->type === 'drop' ? 'PREÇO CAIU' : 'NOVO' }}</span>
                            <span class="max-w-64 truncate">{{ $event->title }}</span>
                            <span class="price">{{ \App\Support\Brl::format($event->new_price) }}</span>
                        </a></li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>
@endif

<div class="wrap space-y-16 pt-14">
    <section>
        <h2 class="heading mb-5">Categorias</h2>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
            @foreach (config('comparator.categories') as $id => $category)
                <a href="{{ route('site.category', $category['slug']) }}" class="panel flex flex-col gap-3 p-4 transition-colors hover:border-brand/60 sm:flex-row sm:p-5">
                    @svg($category['icon'], 'size-7 shrink-0 text-brand')
                    <span><span class="block font-display font-semibold">{{ $category['name'] }}</span><span class="mt-0.5 block text-sm text-soft">{{ $category['intro'] }}</span><span class="mt-2 block text-xs text-soft">{{ $counts[$id] ?? 0 }} produtos</span></span>
                </a>
            @endforeach
        </div>
    </section>

    @if ($models->isNotEmpty())
        <section>
            <h2 class="heading">Modelos com mais opções</h2>
            <p class="mb-5 mt-1 text-sm text-soft">Escolha o modelo e veja todas as versões, da mais barata para a mais cara.</p>
            <div class="cards">@foreach ($models as $group) @include('site.partials.model-card') @endforeach</div>
        </section>
    @endif

    @if ($deals->isNotEmpty())
        <section>
            <div class="mb-5 flex items-baseline justify-between gap-4"><h2 class="heading">Maiores quedas</h2><a href="{{ route('site.deals') }}" class="text-sm text-brand hover:underline">Ver todas</a></div>
            <div class="cards">@foreach ($deals as $product) @include('site.partials.card') @endforeach</div>
        </section>
    @endif

    @if ($compare->isNotEmpty())
        <section>
            <h2 class="heading">Onde comparar rende mais</h2>
            <p class="mb-5 mt-1 text-sm text-soft">O mesmo produto, com a maior diferença entre lojas.</p>
            <div class="cards">@foreach ($compare as $product) @include('site.partials.card') @endforeach</div>
        </section>
    @endif

    <section>
        <h2 class="heading mb-5">Guias de compra</h2>
        @include('site.partials.guides', ['guides' => config('guides')])
    </section>

    <section>
        <h2 class="heading mb-5">Perguntas frequentes</h2>
        <div class="panel divide-y divide-line px-5">
            @foreach ([
                'De onde vêm os preços?' => 'Lemos o catálogo das lojas várias vezes por dia. O preço mostrado é o à vista, sem frete. Confirme sempre na loja antes de comprar.',
                'Quando recebo um alerta?' => 'Quando o preço fica muito abaixo da mediana de 30 dias e continua assim em uma segunda checagem. O produto precisa ter '.config('comparator.alerts.min_history_days').' dias de histórico.',
                'O que é a página de um modelo?' => 'Ela reúne as versões de várias marcas com o mesmo chip, como todas as RTX 5060. São produtos diferentes, então compare também garantia, tamanho e refrigeração.',
            ] as $question => $answer)
                <details class="py-4"><summary class="font-semibold">{{ $question }}</summary><p class="mt-2 max-w-3xl text-soft">{{ $answer }}</p></details>
            @endforeach
        </div>
    </section>
</div>
@endsection
