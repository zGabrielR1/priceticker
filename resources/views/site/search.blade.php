@extends('site.layout')
@section('title', $term === '' ? 'Busca' : 'Busca: '.$term)
@section('meta')<meta name="robots" content="noindex">@endsection
@section('content')
<div class="wrap pt-8">
    <h1 class="heading">{{ $term === '' ? 'Buscar produtos' : 'Resultados para "'.$term.'"' }}</h1>
    <form action="{{ route('site.search') }}" class="mt-4 flex max-w-xl gap-2">
        <input type="search" name="q" value="{{ $term }}" maxlength="80" aria-label="Buscar produtos" class="field"><button class="btn btn-brand">Buscar</button>
    </form>
    @if ($products->isEmpty())
        <p class="panel mt-6 p-8 text-center text-soft">{{ $term === '' ? 'Digite um modelo, como "RTX 5070".' : 'Nenhum produto encontrado. Tente só o modelo, como "RTX 5070".' }}</p>
    @else
        @if ($models->isNotEmpty())
            <h2 class="mb-3 mt-8 font-display font-semibold">Modelos</h2>
            <div class="cards">@foreach ($models as $group) @include('site.partials.model-card') @endforeach</div>
        @endif
        <p class="mb-4 mt-8 text-sm text-soft">{{ $products->total() }} produtos</p>
        <div class="cards">@foreach ($products as $product) @include('site.partials.card') @endforeach</div>
        {{ $products->links('site.partials.pagination') }}
    @endif
</div>
@endsection
