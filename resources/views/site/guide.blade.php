@extends('site.layout')
@section('title', $guide['title'])
@section('description', $guide['summary'])
@section('content')
@php($category = config('comparator.categories.'.$guide['category']))
<article class="wrap max-w-3xl pt-8">
    <a href="{{ route('site.guides') }}" class="text-sm text-soft hover:text-ink">Guias</a>
    <h1 class="mt-2 text-3xl font-extrabold tracking-tight">{{ $guide['title'] }}</h1>
    <p class="mt-2 text-soft">{{ $guide['summary'] }}</p>
    @foreach ($guide['sections'] as $heading => $text)
        <h2 class="mt-8 text-lg font-bold">{{ $heading }}</h2>
        <p class="mt-2 leading-relaxed text-zinc-300">{{ $text }}</p>
    @endforeach
    <a href="{{ route('site.category', $category['slug']) }}" class="btn btn-brand mt-10">Comparar {{ mb_strtolower($category['name']) }}</a>
</article>
@endsection
