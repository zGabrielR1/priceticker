<x-filament-panels::page>
    <div wire:poll.30s>
        <p class="mb-4 text-sm text-gray-500">Offers matching your active watches. Prices in BRL; shipping is extra. Refreshes every 30 seconds.</p>
        <div class="mb-6 flex flex-wrap gap-3 text-sm">
            @foreach ($sources as $source)
                <span>{{ $source['name'] }}: {{ $source['state'] }}</span>
            @endforeach
        </div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($feed['data'] as $offer)
                <x-filament::section wire:key="deal-{{ $offer['watch_id'] }}-{{ $offer['id'] }}">
                    <p class="text-sm text-gray-500">{{ $offer['watch_name'] }}</p>
                    <h2 class="font-semibold">{{ $offer['title'] }}</h2>
                    <p class="my-3 text-xl font-bold">R$ {{ number_format((float) $offer['price'], 2, ',', '.') }}</p>
                    <p class="text-sm">{{ $offer['reason'] }}</p>
                    <p class="mb-3 text-xs text-gray-500">Checked {{ \Carbon\Carbon::parse($offer['observed_at'])->diffForHumans() }}</p>
                    <x-filament::link :href="$offer['url']" target="_blank" rel="noopener noreferrer">View at retailer</x-filament::link>
                </x-filament::section>
            @empty
                <p>No matching offers yet. Add an active watch with keywords and a target price, then check source status above.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
