<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Watch;
use App\Services\Discovery\CatalogAdapter;
use App\Services\Discovery\DealMatcher;
use App\Services\Discovery\DiscoveryIngestor;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoveryController
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('discovery_matches as matches')
            ->join('watches', 'watches.id', '=', 'matches.watch_id')
            ->join('discovery_offers as offers', 'offers.id', '=', 'matches.offer_id')
            ->where('watches.user_id', $request->user()->id)->where('watches.is_active', true)
            ->where('matches.expires_at', '>', now())->where('offers.available', true)
            ->whereIn('offers.source', array_keys(config('discovery.sources', [])))
            ->orderByDesc('offers.observed_at')->orderByDesc('matches.id')
            ->select('offers.*', 'matches.reason', 'matches.watch_id', 'matches.expires_at', 'watches.name as watch_name');
        // Re-evaluate current rules so edits cannot leave obsolete matches visible.
        $watches = Watch::where('user_id', $request->user()->id)->get()->keyBy('id');
        $rows = collect();
        // Apply the display limit after current rules, so obsolete matches
        // cannot crowd valid offers out of the inbox.
        $query->chunk(100, function ($batch) use (&$rows, $watches) {
            // Fetch histories once for the whole inbox, even when an offer matches
            // several watches. Mobile refreshes must not issue one query per card.
            $histories = DB::table('discovery_samples')->whereIn('offer_id', $batch->pluck('id')->unique())
                ->where('day', '>=', now()->subDays(31)->toDateString())
                ->where('day', '<', now()->toDateString())->get()->groupBy('offer_id');
            $valid = $batch->filter(function ($row) use ($watches, $histories) {
                // A watch can be deleted between the inbox and watch queries.
                $watch = $watches->get($row->watch_id);
                if (! $watch) {
                    return false;
                }
                $observedAt = CarbonImmutable::parse($row->observed_at);
                $history = $histories->get($row->id, collect())
                    ->filter(fn ($sample) => $sample->day < $observedAt->toDateString() && $sample->day >= $observedAt->subDays(30)->toDateString())
                    ->pluck('price')->map(fn ($p) => (float) $p)->all();
                $reason = app(DealMatcher::class)->reason($watch, (array) $row, $history, $row->source);
                if ($reason === null) {
                    return false;
                }
                $row->reason = $reason;

                return true;
            })->values();

            $rows = $rows->concat($valid)->take(100)->values();

            return $rows->count() < 100;
        });

        $rows->each(function ($row) {
            $row->observed_at = Carbon::parse($row->observed_at)->toIso8601String();
            $row->expires_at = Carbon::parse($row->expires_at)->toIso8601String();
        });

        return response()->json(['data' => $rows, 'checked_at' => now()->toIso8601String()]);
    }

    public function sources(): JsonResponse
    {
        $sources = [];
        foreach (config('discovery.sources', []) as $id => $source) {
            $status = Cache::get('discovery:status:'.$id);
            $staleAfter = max(120, 2 * (int) ($source['interval_seconds'] ?? 300));
            if (empty($source['endpoint'])) {
                $staleAfter = (int) config('discovery.ttl_minutes') * 60;
            }
            $state = 'waiting';
            if ($status) {
                $state = empty($status['healthy']) ? 'failed' : 'healthy';
                if ($state === 'healthy' && CarbonImmutable::parse($status['checked_at'])->addSeconds($staleAfter)->isPast()) {
                    $state = 'stale';
                }
            }
            $sources[] = ['id' => $id, 'name' => $source['name'] ?? $id, 'origin' => $source['origin'], 'status' => $status, 'state' => $state];
        }

        return response()->json(['data' => $sources]);
    }

    public function ingest(Request $request, string $source, CatalogAdapter $adapter, DiscoveryIngestor $ingestor): JsonResponse
    {
        $secret = config('discovery.webhook_secret');
        $timestamp = $request->header('X-Discovery-Timestamp', '');
        abort_unless($secret && ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300, 401);
        $expected = hash_hmac('sha256', $timestamp.'.'.$source.'.'.$request->getContent(), $secret);
        abort_unless(hash_equals($expected, $request->header('X-Discovery-Signature', '')), 401);
        $definition = config('discovery.sources', [])[$source] ?? null;
        abort_unless($definition, 404);
        abort_if(strlen($request->getContent()) > 5_000_000, 413);
        $request->validate([
            'observed_at' => ['required', 'string', 'date', 'regex:/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:\\.\\d{1,6})?(?:Z|[+-]\\d{2}:\\d{2})$/'],
            'products' => [($definition['driver'] ?? '') === 'vtex' ? 'present' : 'sometimes', 'array'],
        ]);
        $payload = $request->json()->all();
        $catalog = ($definition['driver'] ?? '') === 'vtex' ? ($payload['products'] ?? []) : $payload;
        $rows = $adapter->normalize($definition, $catalog);
        $matches = $ingestor->ingest($source, $rows, CarbonImmutable::parse($payload['observed_at']));
        Cache::put('discovery:status:'.$source, ['checked_at' => now()->toIso8601String(), 'offers' => count($rows), 'matches' => $matches, 'healthy' => true], now()->addDays(7));

        return response()->json(['accepted' => count($rows), 'matches' => $matches]);
    }
}
