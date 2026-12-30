<?php

namespace App\Console\Commands;

use App\Services\Comparator\ProductCatalog;
use App\Services\Discovery\AwinFeed;
use App\Services\Discovery\CatalogAdapter;
use App\Services\Discovery\CatalogHttpException;
use App\Services\Discovery\DiscoveryIngestor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

class DiscoverDeals extends Command
{
    protected $signature = 'discovery:poll {--force : Ignore source polling interval and the time budget}';

    protected $description = 'Poll bounded direct retailer catalogs, update prices and raise alerts';

    /** Seconds one run may start new work. The rest stays due for the next minute's run. */
    private const int BUDGET = 50;

    private const int MAX_BYTES = 5_000_000;

    private AwinFeed $feed;

    public function handle(CatalogAdapter $adapter, DiscoveryIngestor $ingestor, ProductCatalog $catalog, AwinFeed $feed): int
    {
        $this->feed = $feed;
        $failed = false;
        $deadline = microtime(true) + self::BUDGET;
        foreach (config('discovery.sources', []) as $id => $source) {
            if (empty($source['endpoint'])) {
                continue; // Push-only source.
            }
            if (! $this->option('force')) {
                if (microtime(true) > $deadline) {
                    break;
                }
                if (! Cache::add('discovery:due:'.$id, true, max(60, (int) ($source['interval_seconds'] ?? 300)))) {
                    continue;
                }
            }
            // An optional store's refusal is expected, so it does not fail the run.
            $read = $this->poll((string) $id, $source, $adapter, $ingestor);
            $failed = $failed || (! $read && empty($source['optional']));
        }

        if (Cache::add('discovery:favorites:due', true, 900) || $this->option('force')) {
            $this->refreshFavorites($adapter, $ingestor);
        }
        DB::table('discovery_matches')->where('expires_at', '<', now())->delete();
        if (Cache::add('discovery:cleanup:due', true, 3600)) {
            $this->cleanUp($catalog);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function poll(string $id, array $source, CatalogAdapter $adapter, DiscoveryIngestor $ingestor): bool
    {
        try {
            [$offers, $matches] = ($source['driver'] ?? '') === 'awin' ? $this->readFeed($id, $source, $ingestor) : $this->readPages($id, $source, $adapter, $ingestor);
            Cache::put('discovery:status:'.$id, ['checked_at' => now()->toIso8601String(), 'offers' => $offers, 'matches' => $matches, 'healthy' => true], now()->addDays(7));
            Cache::forget('discovery:failures:'.$id);
            $this->info($id.': '.$offers.' offers, '.$matches.' matches');

            return true;
        } catch (Throwable $e) {
            // Isolate failing stores and back off rather than spinning on blocks.
            $failures = min(6, (int) Cache::get('discovery:failures:'.$id, 0) + 1);
            Cache::put('discovery:failures:'.$id, $failures, now()->addDay());
            Cache::put('discovery:due:'.$id, true, min(3600, 60 * (2 ** $failures)));
            // The scheduler discards the output, so the cause is kept in the status and the log.
            $error = $e instanceof CatalogHttpException ? 'HTTP '.$e->getCode() : class_basename($e);
            Cache::put('discovery:status:'.$id, ['checked_at' => now()->toIso8601String(), 'healthy' => false, 'error' => $error], now()->addDays(7));
            Log::warning('Store catalog not read', ['source' => $id, 'error' => mb_substr($e->getMessage(), 0, 500)]);
            $this->error($id.': '.$e->getMessage());

            return false;
        }
    }

    /** @return array{0: int, 1: int} Offers and matches. */
    private function readPages(string $id, array $source, CatalogAdapter $adapter, DiscoveryIngestor $ingestor): array
    {
        $offers = 0;
        $matches = 0;
        $size = max(1, (int) ($source['page_size'] ?? 50));
        $pages = str_contains($source['endpoint'], '{') ? max(1, (int) ($source['pages'] ?? 1)) : 1;
        // Each page is stored before the next one is read, so memory stays flat.
        for ($page = 1; $page <= $pages; $page++) {
            $observedAt = CarbonImmutable::now();
            $rows = $adapter->normalize($source, $this->fetch(strtr($source['endpoint'], [
                '{page}' => $page, '{from}' => ($page - 1) * $size, '{to}' => $page * $size - 1,
            ]), $source['driver'] ?? ''));
            $matches += $ingestor->ingest($id, $rows, $observedAt);
            $offers += count($rows);
            if ($rows === []) {
                break;
            }
        }

        return [$offers, $matches];
    }

    /** @return array{0: int, 1: int} Offers and matches. */
    private function readFeed(string $id, array $source, DiscoveryIngestor $ingestor): array
    {
        // Awin asks scheduled readers not to arrive in the first seconds of the minute.
        Sleep::for(random_int(10, 30))->seconds();
        $path = $this->feed->download($source['endpoint']);
        try {
            // Reading the same file twice proves nothing new. Storing it again would let an
            // old price pass as the second check that a drop alert needs.
            $hash = (string) hash_file('sha256', $path);
            $last = Cache::get('discovery:feed:'.$id);
            if (is_array($last) && $last['hash'] === $hash) {
                return [$last['offers'], 0];
            }
            $offers = 0;
            $matches = 0;
            foreach ($this->feed->batches($path, $source['origin']) as $rows) {
                $matches += $ingestor->ingest($id, $rows, CarbonImmutable::now());
                $offers += count($rows);
            }
            if ($offers === 0) {
                throw new RuntimeException('The feed has no hardware with a current price.');
            }
            Cache::put('discovery:feed:'.$id, ['hash' => $hash, 'offers' => $offers], now()->addDays(7));

            return [$offers, $matches];
        } finally {
            @unlink($path);
        }
    }

    private function fetch(string $url, string $driver): mixed
    {
        // Endpoints are operator configuration. No redirects to affiliate/other hosts.
        $response = Http::withHeaders([
            // Many retail WAFs drop Guzzle's default agent; identify like the probe does.
            'User-Agent' => config('app.name', 'PriceTicker').'/'.config('app.version', 'dev'),
        ])->accept($driver === 'shoppub' ? 'text/html' : 'application/json')->timeout(20)->withoutRedirecting()->get($url);
        if (! $response->successful()) {
            throw new CatalogHttpException('Catalog HTTP '.$response->status(), $response->status());
        }
        if (strlen($response->body()) > self::MAX_BYTES) {
            throw new RuntimeException('Catalog exceeds 5 MB budget');
        }

        // Shoppub has no catalog API, so its adapter reads the page itself.
        return $driver === 'shoppub' ? ['html' => $response->body()] : $response->json();
    }

    /** A favorite must stay up to date after it leaves the listing pages a source reads. */
    private function refreshFavorites(CatalogAdapter $adapter, DiscoveryIngestor $ingestor): void
    {
        $sources = array_filter(config('discovery.sources', []), fn (array $source): bool => ! empty($source['product_endpoint']));
        $offers = DB::table('discovery_offers')->whereIn('source', array_keys($sources))
            ->whereIn('product_id', DB::table('favorites')->select('product_id'))
            ->where('observed_at', '<', now()->subMinutes(40))
            ->orderBy('observed_at')->limit(20)->get();
        foreach ($offers as $offer) {
            $source = $sources[$offer->source];
            try {
                $observedAt = CarbonImmutable::now();
                $payload = $this->fetch(strtr($source['product_endpoint'], [
                    '{id}' => rawurlencode($offer->sku), '{path}' => (string) parse_url($offer->url, PHP_URL_PATH),
                ]), $source['driver']);
                if ($source['driver'] === 'kabum') {
                    $payload = ['data' => [$payload]];
                }
                $rows = array_filter($adapter->normalize($source, $payload), fn (array $row): bool => $row['sku'] === $offer->sku);
                if ($rows !== []) {
                    $ingestor->ingest($offer->source, array_values($rows), $observedAt);
                }
            } catch (Throwable $e) {
                $this->warn($offer->source.' favorite: '.$e->getMessage());
            }
        }
    }

    private function cleanUp(ProductCatalog $catalog): void
    {
        $oldest = now()->subDays(config()->integer('comparator.history_days'));
        DB::table('discovery_samples')->where('day', '<', $oldest->toDateString())->delete();
        DB::table('discovery_offers')->where('observed_at', '<', $oldest)->delete();
        DB::table('price_events')->where('created_at', '<', $oldest)->delete();
        $catalog->expireStale();
    }
}
