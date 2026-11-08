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
        foreach ($sources as $id => $source) {
            $status = Cache::get('discovery:status:'.$id);
            if (! empty($status['healthy']) && ! empty($status['checked_at'])
                && CarbonImmutable::parse($status['checked_at'])->addSeconds(max(120, 2 * ($source['interval_seconds'] ?? 300)))->isFuture()) {
                $healthy++;
            }
        }
        $heartbeat = Cache::get('discovery:delivery:ntfy:heartbeat');
        $workerHealthy = $heartbeat && CarbonImmutable::parse($heartbeat)->addMinutes(5)->isFuture();
        $deliveryErrors = DB::table('alert_deliveries')->where('channel', 'ntfy')->where('status', 'failed')
            ->where('updated_at', '>=', now()->subDay())->exists();
        $ok = ! $deliveryErrors && count($sources) > 0 && $healthy === count($sources) && $workerHealthy;

        // Deliberately expose no account, topic, product or credential data.
        return response()->json(['healthy' => (bool) $ok, 'sources_healthy' => $healthy,
            'sources_configured' => count($sources), 'push_delivery_errors' => $deliveryErrors, 'push_worker_healthy' => (bool) $workerHealthy], $ok ? 200 : 503);
    }
}
