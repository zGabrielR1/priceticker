<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DiscoveryHealthController
{
    public function __invoke(): JsonResponse
    {
        $sources = config('discovery.sources', []);
        // One query for all of them: the database is far from the server.
        $statuses = Cache::many(array_map(fn (int|string $id): string => 'discovery:status:'.$id, array_keys($sources)));
        $healthy = 0;
        $stores = [];
        foreach ($sources as $id => $source) {
            // Sources without a store name count on their own.
            $store = $source['store'] ?? $id;
            $stores[$store] ??= ['fresh' => 0, 'sources' => 0, 'error' => null, 'optional' => ! empty($source['optional'])];
            $stores[$store]['sources']++;
            $status = $statuses['discovery:status:'.$id] ?? null;
            if (! empty($status['healthy']) && ! empty($status['checked_at'])
                && CarbonImmutable::parse($status['checked_at'])->addSeconds(max(120, 2 * ($source['interval_seconds'] ?? 300)))->isFuture()) {
                $healthy++;
                $stores[$store]['fresh']++;
            } elseif (! empty($status['error'])) {
                $stores[$store]['error'] = $status['error'];
            }
        }
        $heartbeat = Cache::get('discovery:delivery:ntfy:heartbeat');
        $workerHealthy = $heartbeat && CarbonImmutable::parse($heartbeat)->addMinutes(5)->isFuture();
        $deliveryErrors = DB::table('alert_deliveries')->whereIn('channel', ['ntfy', 'whatsapp'])->where('status', 'failed')
            ->where('updated_at', '>=', now()->subDay())->exists();
        // One category failing is not an outage; a main store with no fresh prices at all is.
        $required = array_filter($stores, fn (array $store): bool => ! $store['optional']);
        $silent = array_filter($required, fn (array $store): bool => $store['fresh'] === 0);
        $ok = ! $deliveryErrors && $required !== [] && $silent === [] && $workerHealthy;

        // Deliberately expose no account, topic, product or credential data.
        return response()->json(['healthy' => (bool) $ok, 'sources_healthy' => $healthy,
            'sources_configured' => count($sources), 'stores' => $stores, 'push_delivery_errors' => $deliveryErrors, 'push_worker_healthy' => (bool) $workerHealthy], $ok ? 200 : 503);
    }
}
