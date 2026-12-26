<div class="grid gap-3 md:grid-cols-3">
    @foreach ($guides as $slug => $guide)
        <a href="{{ route('site.guide', $slug) }}" class="panel p-5 transition-colors hover:border-zinc-500">
            <span class="font-semibold">{{ $guide['title'] }}</span>
            <span class="mt-1 block text-sm text-soft">{{ $guide['summary'] }}</span>
        </a>
    @endforeach
</div>
