{{-- $history: days and, for each line, a name, a colour and its prices. --}}
@php($brl = \App\Support\Brl::format(...))
<div class="panel mt-4 p-4">
    @if (count($history['stores']) > 1)
        <ul class="mb-3 flex flex-wrap gap-4 text-sm">@foreach ($history['stores'] as $store)<li class="flex items-center gap-2"><span class="h-0.5 w-4" style="background: {{ $store['color'] }}"></span>{{ $store['name'] }}</li>@endforeach</ul>
    @endif
    <div class="relative h-64 sm:h-72"><canvas id="price-history" role="img" aria-label="Gráfico do preço por dia. Os mesmos dados estão na tabela abaixo."></canvas></div>
    <script type="application/json" id="price-history-data">@json($history)</script>
    <details class="mt-4 text-sm">
        <summary class="text-soft hover:text-ink">Ver em tabela</summary>
        <div class="mt-3 max-h-72 overflow-auto"><table class="w-full text-left">
            <thead class="text-soft"><tr><th class="py-1 font-medium">Dia</th>@foreach ($history['stores'] as $store)<th class="py-1 text-right font-medium">{{ $store['name'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach (array_reverse($history['days'], true) as $index => $day)<tr class="border-t border-line"><td class="py-1">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m/Y') }}</td>@foreach ($history['stores'] as $store)<td class="py-1 text-right tabular-nums">{{ $brl($store['prices'][$index]) }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
    </details>
</div>
