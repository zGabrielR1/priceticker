@extends('site.layout')
@section('title', 'Maiores quedas de preço')
@section('content')
<div class="wrap pt-8">
    <h1 class="heading">Maiores quedas</h1>
    <p class="mb-6 mt-1 max-w-2xl text-sm text-soft">Comparamos o preço de hoje com a mediana dos últimos 30 dias que nós mesmos registramos. O "de/por" das lojas não entra na conta.</p>
    @if ($products->isEmpty())
        <p class="panel p-8 text-center text-soft">Nenhuma queda relevante agora. Um produto só aparece aqui depois de {{ config('comparator.alerts.min_history_days') }} dias de histórico.</p>
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">@foreach ($products as $product) @include('site.partials.card') @endforeach</div>
    @endif
</div>
@endsection
