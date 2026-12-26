@extends('site.layout')
@section('title', 'Favoritos e alertas')
@section('meta')<meta name="robots" content="noindex">@endsection
@section('content')
<div class="wrap grid gap-10 grid-cols-1 pt-8 lg:grid-cols-[1fr_22rem]">
    <section>
        <h1 class="heading">Favoritos e alertas</h1>
        <p class="mt-1 max-w-2xl text-sm text-soft">Você recebe um aviso só quando o preço fica muito abaixo da mediana de 30 dias, continua assim em uma segunda checagem e há pelo menos {{ config('comparator.alerts.min_history_days') }} dias de histórico.</p>
        @forelse ($favorites as $favorite)
            @php($product = $favorite->product)
            <article class="panel mt-4 flex flex-wrap items-center gap-4 p-4">
                <div class="size-16 shrink-0 rounded-lg bg-white p-1">@if ($product->image_url)<img src="{{ $product->image_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" data-fallback class="size-full object-contain">@endif</div>
                <div class="min-w-48 flex-1">
                    <h2 class="line-clamp-2 text-sm font-medium"><a class="hover:underline" href="{{ route('site.product', $product) }}">{{ $product->title }}</a></h2>
                    <p class="mt-1 text-sm"><span class="price">{{ $product->best_price ? \App\Support\Brl::format($product->best_price) : 'Sem estoque' }}</span>
                        <span class="text-soft">@if ($product->history_days < config('comparator.alerts.min_history_days')) · histórico: {{ $product->history_days }} de {{ config('comparator.alerts.min_history_days') }} dias @elseif ($product->median_price) · avisa em {{ \App\Support\Brl::format($product->median_price * (1 - $favorite->min_drop_percent / 100)) }} ou menos @endif</span></p>
                    @if ($favorite->last_alerted_at)<p class="text-xs text-soft">Último aviso: {{ \App\Support\Brl::format($favorite->last_alert_price) }} em {{ $favorite->last_alerted_at->format('d/m/Y H:i') }}</p>@endif
                </div>
                <form method="post" action="{{ route('site.favorites.update', $product) }}" class="flex flex-wrap items-center gap-2 text-sm">
                    @csrf @method('patch')
                    <select name="min_drop_percent" aria-label="Queda mínima" class="field w-auto">@foreach (\App\Http\Controllers\Site\FavoriteController::SENSITIVITIES as $percent)<option value="{{ $percent }}" @selected($favorite->min_drop_percent === $percent)>Queda de {{ $percent }}%</option>@endforeach</select>
                    <select name="alerts_enabled" aria-label="Alerta" class="field w-auto"><option value="1" @selected($favorite->alerts_enabled)>Avisar</option><option value="0" @selected(! $favorite->alerts_enabled)>Pausado</option></select>
                    <button class="btn">Salvar</button>
                </form>
                <form method="post" action="{{ route('site.favorites.destroy', $product) }}">@csrf @method('delete')<button class="btn px-2.5" aria-label="Remover {{ $product->title }}">@svg('heroicon-o-trash', 'size-4')</button></form>
            </article>
        @empty
            <p class="panel mt-6 p-8 text-center text-soft">Nenhum favorito ainda. Toque no coração de um produto para acompanhar o preço.</p>
        @endforelse

        @if ($alerts->isNotEmpty())
            <h2 class="heading mb-3 mt-10">Últimos avisos</h2>
            <ul class="panel divide-y divide-line text-sm">
                @foreach ($alerts as $alert)
                    <li class="px-4 py-3"><p class="font-medium">{{ $alert->data['title'] }}</p><p class="text-soft">{{ $alert->data['body'] ?? '' }}</p><time class="text-xs text-soft">{{ $alert->created_at->format('d/m/Y H:i') }}</time></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="panel h-fit p-5" aria-labelledby="celular">
        <h2 id="celular" class="text-lg font-bold">Avisos no celular</h2>
        <form method="post" action="{{ route('site.favorites.channels') }}" class="mt-4 space-y-5 text-sm">
            @csrf @method('put')
            <fieldset class="space-y-3">
                <input type="hidden" name="whatsapp" value="0">
                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="whatsapp" value="1" class="size-4 accent-emerald-500" @checked(old('whatsapp', $whatsappOn))> WhatsApp</label>
                @unless ($whatsappAvailable)<p class="text-amber-400">O administrador desativou este canal.</p>@endunless
                <label class="block"><span class="text-soft">Número com DDI e DDD</span><input class="field mt-1" name="phone" inputmode="tel" autocomplete="tel" value="{{ old('phone', $whatsapp['phone']) }}" placeholder="5511999999999"></label>
                @if ($whatsapp['driver'] === \App\Services\WhatsAppClient::CALLMEBOT)
                    <label class="block"><span class="text-soft">Chave do CallMeBot</span><input class="field mt-1" name="api_key" type="password" autocomplete="off" placeholder="{{ $whatsapp['api_key'] !== '' ? 'Salva. Preencha só para trocar.' : 'Recebida pelo WhatsApp' }}"></label>
                    <p class="text-xs text-soft">Peça a sua chave grátis pelo WhatsApp seguindo os passos em <a class="text-brand hover:underline" href="https://www.callmebot.com/blog/free-api-whatsapp-messages/" target="_blank" rel="noopener">callmebot.com</a>. As mensagens passam pelo serviço deles.</p>
                @endif
            </fieldset>
            <fieldset class="space-y-3 border-t border-line pt-5">
                <input type="hidden" name="ntfy" value="0">
                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="ntfy" value="1" class="size-4 accent-emerald-500" @checked(old('ntfy', $ntfyOn))> App ntfy</label>
                @unless ($ntfyAvailable)<p class="text-amber-400">O administrador ainda não ativou este canal.</p>@endunless
                <label class="block"><span class="text-soft">Tópico secreto</span><input class="field mt-1" name="topic" autocomplete="off" value="{{ old('topic', $ntfyTopic) }}" placeholder="hardware-{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10)) }}"></label>
                <p class="text-xs text-soft">Instale o app ntfy e assine o mesmo tópico. Quem souber o nome consegue ler os avisos.</p>
            </fieldset>
            <button class="btn btn-brand w-full">Salvar</button>
        </form>
        <form method="post" action="{{ route('site.favorites.test') }}" class="mt-3">@csrf<button class="btn w-full">Enviar mensagem de teste</button></form>
    </section>
</div>
@endsection
