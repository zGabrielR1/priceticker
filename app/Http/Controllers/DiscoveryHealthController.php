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
        $healthy = 0;
        $stores = [];
        foreach ($sources as $id => $source) {
            // Sources without a store name count on their own.
            $store = $source['store'] ?? $id;
            $stores[$store] ??= false;
            $status = Cache::get('discovery:status:'.$id);
            if (! empty($status['healthy']) && ! empty($status['checked_at'])
                && CarbonImmutable::parse($status['checked_at'])->addSeconds(max(120, 2 * ($source['interval_seconds'] ?? 300)))->isFuture()) {
                $healthy++;
                $stores[$store] = true;
            }
        }
        $heartbeat = Cache::get('discovery:delivery:ntfy:heartbeat');
        $workerHealthy = $heartbeat && CarbonImmutable::parse($heartbeat)->addMinutes(5)->isFuture();
        $deliveryErrors = DB::table('alert_deliveries')->whereIn('channel', ['ntfy', 'whatsapp'])->where('status', 'failed')
            ->where('updated_at', '>=', now()->subDay())->exists();
        // One category failing is not an outage; a store with no fresh prices at all is.
        $ok = ! $deliveryErrors && $stores !== [] && ! in_array(false, $stores, true) && $workerHealthy;

        // Deliberately expose no account, topic, product or credential data.
        return response()->json(['healthy' => (bool) $ok, 'sources_healthy' => $healthy,
            'sources_configured' => count($sources), 'push_delivery_errors' => $deliveryErrors, 'push_worker_healthy' => (bool) $workerHealthy], $ok ? 200 : 503);
    }
}
