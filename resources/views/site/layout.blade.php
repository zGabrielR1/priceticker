@php($categories = config('comparator.categories'))
@php($storeNames = app(\App\Services\Comparator\ProductListing::class)->storeNames())
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @auth<meta name="csrf-token" content="{{ csrf_token() }}">@endauth

    <meta name="theme-color" content="#111111">
    <title>@hasSection('title')@yield('title') | {{ config('app.name') }}@else{{ config('app.name') }} | Compare preços de hardware @endif</title>
    <meta name="description" content="@yield('description', 'Compare preços de hardware em lojas do Brasil, veja o histórico real e receba um aviso quando o preço cair de verdade.')">
    @yield('meta')
    <link rel="icon" href="/favicon.ico">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=inter:400,500,600,700|poppins:600,700&display=swap">
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body class="flex min-h-screen flex-col">
<a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-raised focus:px-3 focus:py-2">Pular para o conteúdo</a>
<header class="sticky top-0 z-30 border-b border-line bg-page/95 backdrop-blur">
    <div class="wrap flex h-18 items-center gap-2 sm:gap-3">
        <a href="{{ route('home') }}" class="mr-auto flex items-center gap-2 font-display text-lg font-bold tracking-tight lg:mr-4">
            @svg('heroicon-s-arrow-trending-down', 'size-6 text-brand') {{ config('app.name') }}
        </a>
        <details class="relative" data-menu>
            <summary class="flex list-none items-center gap-1.5 rounded-lg px-2 py-2 font-semibold hover:text-brand sm:px-3"><span class="hidden sm:inline">Categorias</span><span class="sm:hidden" aria-label="Menu">@svg('heroicon-o-bars-3', 'size-6')</span>@svg('heroicon-o-chevron-down', 'hidden size-4 sm:block')</summary>
            <nav aria-label="Categorias" class="panel absolute -right-24 mt-2 w-64 p-1.5 text-sm shadow-xl sm:left-0 sm:right-auto">
                @foreach ($categories as $id => $item)
                    <a href="{{ route('site.category', $item['slug']) }}" @class(['flex items-center gap-3 rounded-lg px-3 py-2.5 hover:bg-raised', 'text-brand' => ($key ?? null) === $id])>@svg($item['icon'], 'size-5 text-brand') {{ $item['name'] }}</a>
                @endforeach
                <div class="mt-1.5 border-t border-line pt-1.5 lg:hidden">
                    @foreach (['site.deals' => 'Maiores quedas', 'site.compare' => 'Comparar', 'site.guides' => 'Guias'] as $route => $label)<a href="{{ route($route) }}" class="block rounded-lg px-3 py-2.5 hover:bg-raised">{{ $label }}</a>@endforeach
                </div>
            </nav>
        </details>
        <nav aria-label="Principal" class="hidden items-center font-semibold lg:flex">
            @foreach (['site.deals' => 'Maiores quedas', 'site.compare' => 'Comparar', 'site.guides' => 'Guias'] as $route => $label)<a href="{{ route($route) }}" @class(['whitespace-nowrap rounded-lg px-3 py-2 hover:text-brand', 'text-brand' => request()->routeIs($route)])>{{ $label }}</a>@endforeach
        </nav>
        <button type="button" data-open-search class="hidden flex-1 items-center justify-between rounded-xl border border-line bg-surface py-1.5 pl-4 pr-1.5 text-sm text-soft hover:border-zinc-500 md:flex lg:ml-auto lg:max-w-xs">
            <span>Buscar <kbd class="ml-2 rounded border border-line px-1.5 py-0.5 text-xs">Ctrl K</kbd></span>
            <span class="grid size-8 place-items-center rounded-lg bg-brand text-zinc-950">@svg('heroicon-o-magnifying-glass', 'size-4')</span>
        </button>
        <button type="button" data-open-search class="btn px-2.5 md:hidden" aria-label="Buscar">@svg('heroicon-o-magnifying-glass', 'size-5')</button>
        <a href="{{ route('site.favorites') }}" class="btn px-2.5 sm:px-4" title="Favoritos e alertas">@svg('heroicon-s-bell', 'size-5 sm:size-4')<span class="sr-only whitespace-nowrap xl:not-sr-only">Meus alertas</span></a>
        @auth
            <details class="relative" data-menu>
                <summary class="btn list-none px-2.5" aria-label="Minha conta">@svg('heroicon-o-user', 'size-5')</summary>
                <div class="panel absolute right-0 mt-2 w-52 p-1.5 text-sm shadow-xl">
                    <p class="truncate px-3 py-2 text-soft">{{ auth()->user()->name }}</p>
                    <a class="block rounded-md px-3 py-2 hover:bg-raised" href="{{ route('site.favorites') }}">Favoritos e alertas</a>
                    <a class="block rounded-md px-3 py-2 hover:bg-raised" href="{{ route('filament.admin.pages.home-dashboard') }}">Painel</a>
                    <form method="post" action="{{ route('filament.admin.auth.logout') }}">@csrf<button class="w-full rounded-md px-3 py-2 text-left hover:bg-raised">Sair</button></form>
                </div>
            </details>
        @else
            <a href="{{ route('filament.admin.auth.login') }}" class="btn hidden sm:inline-flex">Entrar</a>
        @endauth
    </div>
</header>

<main id="conteudo" class="flex-1 pb-16">
    @if (session('status'))
        <div class="wrap pt-4"><p role="status" class="panel flex items-center gap-2 border-brand/50 px-4 py-3 text-sm">@svg('heroicon-o-check-circle', 'size-5 text-brand') {{ session('status') }}</p></div>
    @endif
    @if (session('error') || $errors->any())
        <div class="wrap pt-4"><p role="alert" class="panel flex items-center gap-2 border-rose-800 px-4 py-3 text-sm">@svg('heroicon-o-exclamation-triangle', 'size-5 shrink-0 text-rose-400') {{ session('error') ?: implode(' ', $errors->all()) }}</p></div>
    @endif
    @yield('content')
</main>

<footer class="border-t border-line py-8 text-sm text-soft">
    <div class="wrap flex flex-col gap-3 sm:flex-row sm:justify-between">
        <p class="max-w-2xl">@if ($storeNames)Os preços vêm das lojas {{ collect($storeNames)->join(', ', ' e ') }} e podem mudar a qualquer momento. @endif Frete não incluído. Confirme o valor na loja antes de comprar.@if (collect(config('discovery.sources'))->contains('driver', 'awin')) Alguns links são de afiliado: podemos receber comissão, sem custo para você.@endif</p>
        <p class="flex gap-4"><a class="hover:text-ink" href="{{ route('site.compare') }}">Comparar</a><a class="hover:text-ink" href="{{ route('site.guides') }}">Guias</a><a class="hover:text-ink" href="{{ route('site.deals') }}">Maiores quedas</a></p>
    </div>
</footer>

<div id="compare-bar" hidden data-url="{{ route('site.compare') }}" data-limit="{{ \App\Http\Controllers\Site\CatalogController::COMPARE_LIMIT }}" class="fixed inset-x-4 bottom-4 z-10 mx-auto flex max-w-md items-center gap-3 rounded-2xl border border-brand/60 bg-surface p-3 shadow-2xl">
    <p role="status" class="flex-1 pl-1 text-sm"></p>
    <button type="button" class="px-2 text-sm text-soft hover:text-ink">Limpar</button>
    <a href="{{ route('site.compare') }}" class="btn btn-brand">Comparar</a>
</div>

<dialog id="search-dialog" data-url="{{ route('site.suggest') }}" aria-label="Buscar produtos" class="panel m-auto mt-[10vh] w-[calc(100%-2rem)] max-w-xl p-0 text-ink backdrop:bg-black/70">
    <form action="{{ route('site.search') }}" class="flex items-center gap-3 border-b border-line px-4">
        @svg('heroicon-o-magnifying-glass', 'size-5 text-soft')
        <input type="search" name="q" autocomplete="off" maxlength="80" aria-label="Buscar produtos" placeholder="Ex.: RTX 5070, Ryzen 7 7700X" class="w-full bg-transparent py-4 outline-none placeholder:text-zinc-500">
    </form>
    <div data-results aria-live="polite" class="max-h-[60vh] overflow-y-auto p-2">
        <p class="px-3 pb-1 pt-2 text-xs text-soft">Categorias</p>
        @foreach ($categories as $item)
            <a class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm hover:bg-raised" href="{{ route('site.category', $item['slug']) }}">@svg($item['icon'], 'size-5 text-soft') {{ $item['name'] }}</a>
        @endforeach
    </div>
</dialog>
</body>
</html>
