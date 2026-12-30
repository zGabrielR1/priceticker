<?php

namespace Tests\Feature\Api\V1;

use App\Filament\Pages\DealFeed;
use App\Models\Device;
use App\Models\User;
use App\Models\Watch;
use App\Notifications\DiscoveryDealNotification;
use App\Services\AlertDeliveryService;
use App\Services\Discovery\CatalogAdapter;
use App\Services\Discovery\DealMatcher;
use App\Services\Discovery\DiscountAlertPolicy;
use App\Services\Discovery\DiscoveryIngestor;
use App\Services\FcmService;
use App\Services\Helpers\SettingsHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A dedicated SQLite connection makes this suite independent of hosted data.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2025_01_21_115343_create_notifications_table.php'))->up();
        (require database_path('migrations/2026_10_17_000000_create_watches_table.php'))->up();
        (require database_path('migrations/2026_10_28_000000_create_discovery_tables.php'))->up();
        (require database_path('migrations/2026_10_28_010000_add_discovery_observation_watermark.php'))->up();
        (require database_path('migrations/2026_11_08_000000_create_alert_email_deliveries.php'))->up();
        (require database_path('migrations/2026_11_08_010000_generalize_alert_deliveries.php'))->up();
        (require database_path('migrations/2026_11_08_020000_create_discovery_alert_states.php'))->up();
        (require database_path('migrations/2026_12_26_000000_create_comparator_tables.php'))->up();
        (require database_path('migrations/2026_12_28_000000_add_model_to_catalog_products.php'))->up();
        config(['discovery.alerts.require_discount' => false]);
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        config(['discovery.sources' => ['retailer' => ['origin' => 'https://store.example', 'driver' => 'json']]]);
    }

    public function test_removing_a_source_immediately_hides_its_existing_deals(): void
    {
        $this->watch();
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows());
        Sanctum::actingAs(User::findOrFail(1), ['watches:read']);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(1, 'data');
        config(['discovery.sources' => []]);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, DB::table('discovery_offers')->count());
        $this->assertSame(1, DB::table('discovery_samples')->count());
    }

    public function test_source_health_expires_when_updates_stop(): void
    {
        Sanctum::actingAs(User::findOrFail(1), ['watches:read']);
        $this->getJson('/api/v1/discovery/sources')->assertJsonPath('data.0.state', 'waiting');
        Cache::put('discovery:status:retailer', ['healthy' => true, 'checked_at' => now()->toIso8601String()]);
        $this->getJson('/api/v1/discovery/sources')->assertJsonPath('data.0.state', 'healthy');
        $this->travel(31)->minutes();
        $this->getJson('/api/v1/discovery/sources')->assertJsonPath('data.0.state', 'stale');
        Cache::put('discovery:status:retailer', ['healthy' => false, 'checked_at' => now()->toIso8601String()]);
        $this->getJson('/api/v1/discovery/sources')->assertJsonPath('data.0.state', 'failed');
    }

    public function test_obsolete_matches_do_not_hide_valid_deals_beyond_the_first_batch(): void
    {
        $watch = $this->watch();
        $rows = [];
        for ($i = 0; $i < 101; $i++) {
            $row = $this->rows($i === 0 ? 50 : 90)[0];
            $row['sku'] = 'sku-'.$i;
            $rows[] = $row;
        }
        app(DiscoveryIngestor::class)->ingest('retailer', $rows);
        $watch->update(['rules' => ['max_price' => 60]]);
        Sanctum::actingAs(User::findOrFail(1), ['watches:read']);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'sku-0');
    }

    public function test_hardware_feed_refresh_drop_notifications_and_account_isolation(): void
    {
        // The fixtures hold Ibyte's answers only.
        config(['discovery.sources' => array_filter(require config_path('discovery-hardware.php'), fn (string $id): bool => in_array($id, ['ibyte-ssd', 'ibyte-processor', 'ibyte-ram'], true), ARRAY_FILTER_USE_KEY)]);
        DB::table('users')->where('id', 1)->update(['email' => 'hardware@example.test']);
        $this->artisan('discovery:watch-hardware', ['email' => 'hardware@example.test'])->assertSuccessful();
        $this->artisan('discovery:watch-hardware', ['email' => 'hardware@example.test'])->assertSuccessful();
        $this->assertSame(3, Watch::count());
        $catalogs = json_decode(file_get_contents(base_path('scripts/fixtures/hardware_catalog_snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
        Http::fake(function ($request) use ($catalogs) {
            $category = str_contains($request->url(), 'ssd') ? 'ssd' : (str_contains($request->url(), 'processador') ? 'processor' : 'ram');

            return Http::response($catalogs[$category]);
        });
        $this->artisan('discovery:poll', ['--force' => true])->assertSuccessful();
        Sanctum::actingAs(User::findOrFail(1), ['watches:read', 'alerts:read']);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(9, 'data');
        $this->assertCount(9, app(DealFeed::class)->getViewData()['feed']['data']);
        $this->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(9, DB::table('discovery_samples')->count());
        $this->travel(5)->minutes();
        $this->artisan('discovery:poll', ['--force' => true])->assertSuccessful();
        $this->assertSame(3, DB::table('notifications')->count());
        $this->assertSame(9, DB::table('discovery_samples')->count());
        // Controlled price change stays in the isolated test database.
        $this->travel(61)->minutes();
        foreach ($catalogs as $category => $products) {
            $rows = app(CatalogAdapter::class)->normalize(config('discovery.sources.ibyte-'.$category), $products);
            foreach ($rows as &$row) {
                $row['price'] *= 0.9;
            }
            unset($row);
            app(DiscoveryIngestor::class)->ingest('ibyte-'.$category, $rows);
        }
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(9, 'data');
        $this->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(6, 'data');
        Sanctum::actingAs(User::findOrFail(2), ['watches:read', 'alerts:read']);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_email_alert_survives_provider_failure_without_losing_inbox_or_spamming(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['mail' => ['enabled' => true]]];
        User::findOrFail(1)->update(['email' => 'alerts@example.test', 'settings' => ['notifications' => ['mail' => ['enabled' => true]]]]);
        $watch = $this->watch(1, ['max_price' => 100, 'channels' => ['mail']]);
        $ingestor = app(DiscoveryIngestor::class);
        $ingestor->ingest('retailer', $this->rows());
        $ingestor->ingest('retailer', $this->rows());
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(1, DB::table('alert_deliveries')->count());
        config(['services.resend.key' => 'test-key']);
        Http::fake(['api.resend.com/*' => Http::sequence()->push([], 503)->push(['id' => 'email-123'], 200)]);
        $service = app(AlertDeliveryService::class);
        $this->assertSame(1, $service->deliverDue()['retry']);
        $this->assertSame('pending', DB::table('alert_deliveries')->value('status'));
        $this->travel(2)->minutes();
        $this->assertSame(1, $service->deliverDue()['accepted']);
        $this->assertSame('email-123', DB::table('alert_deliveries')->value('provider_id'));
        $service->deliverDue();
        Http::assertSentCount(2);
        $requests = Http::recorded();
        $this->assertSame($requests[0][0]->header('Idempotency-Key'), $requests[1][0]->header('Idempotency-Key'));
        $this->assertSame($requests[0][0]->data(), $requests[1][0]->data());
        $this->travel(61)->minutes();
        $ingestor->ingest('retailer', $this->rows(80));
        $watch->update(['is_active' => false]);
        $this->assertSame(1, $service->deliverDue()['cancelled']);
        Http::assertSentCount(2);
    }

    public function test_email_delivery_respects_user_opt_out_and_watch_channels(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['mail' => ['enabled' => true]]];
        $user = User::findOrFail(1);
        $watch = $this->watch(1, ['max_price' => 100, 'channels' => ['app', 'mail']]);
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows());
        $this->assertSame(0, DB::table('alert_deliveries')->count());
        $user->update(['email' => 'alerts@example.test', 'settings' => ['notifications' => ['mail' => ['enabled' => true]]]]);
        $watch->update(['last_alerted_at' => null, 'rules' => ['max_price' => 100, 'channels' => ['app']]]);
        $this->travel(1)->minutes();
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows(80));
        $this->assertSame(0, DB::table('alert_deliveries')->count());
    }

    public function test_email_outbox_rolls_back_with_the_observation_transaction(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['mail' => ['enabled' => true]]];
        User::findOrFail(1)->update(['email' => 'alerts@example.test', 'settings' => ['notifications' => ['mail' => ['enabled' => true]]]]);
        $this->watch(1, ['max_price' => 100, 'channels' => ['app', 'mail']]);
        DB::beginTransaction();
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows());
        $this->assertSame(1, DB::table('alert_deliveries')->count());
        DB::rollBack();
        $this->assertSame(0, DB::table('alert_deliveries')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_permanent_email_errors_stop_and_user_opt_out_cancels_pending_mail(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['mail' => ['enabled' => true]]];
        $user = User::findOrFail(1);
        $user->update(['email' => 'alerts@example.test', 'settings' => ['notifications' => ['mail' => ['enabled' => true]]]]);
        config(['services.resend.key' => 'test-key']);
        $service = app(AlertDeliveryService::class);
        $message = ['title' => '[TEST] Alert', 'body' => 'Test alert', 'url' => 'https://store.example/product'];
        $service->enqueue($user, $message, 'first-test');
        Http::fake(['api.resend.com/*' => Http::response(['message' => 'Sender not verified'], 403)]);
        $this->assertSame(1, $service->deliverDue()['failed']);
        $service->deliverDue();
        Http::assertSentCount(1);
        $service->enqueue($user, $message, 'second-test');
        $user->update(['settings' => ['notifications' => ['mail' => ['enabled' => false]]]]);
        $this->assertSame(1, $service->deliverDue()['cancelled']);
        Http::assertSentCount(1);
    }

    public function test_ntfy_alerts_are_durable_retry_and_do_not_block_price_ingestion(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['ntfy' => ['enabled' => true, 'server_url' => 'https://ntfy.example.test']]];
        $user = User::findOrFail(1);
        $user->update(['settings' => ['notifications' => ['ntfy' => ['enabled' => true, 'topic' => 'private-test-topic']]]]);
        $watch = $this->watch(1, ['max_price' => 100, 'channels' => ['ntfy']]);
        Http::fake(['ntfy.example.test' => Http::sequence()->push([], 503)->push(['id' => 'ntfy-123', 'event' => 'message'])]);
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows());
        Http::assertNothingSent();
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(1, DB::table('alert_deliveries')->where('channel', 'ntfy')->count());
        $service = app(AlertDeliveryService::class);
        $this->assertSame(1, $service->deliverDue('ntfy')['retry']);
        $this->travel(2)->minutes();
        $this->assertSame(1, $service->deliverDue('ntfy')['accepted']);
        $service->deliverDue('ntfy');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['topic'] === 'private-test-topic'
            && $request['click'] === 'https://store.example/rtx/p'
            && str_contains($request['message'], '90,00'));
        $this->travel(61)->minutes();
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows(80));
        $user->update(['settings' => ['notifications' => ['ntfy' => ['enabled' => false, 'topic' => 'private-test-topic']]]]);
        $this->assertSame(1, $service->deliverDue('ntfy')['cancelled']);
        Http::assertSentCount(2);
    }

    public function test_strict_alerts_wait_for_real_history_and_discount_while_feed_stays_visible(): void
    {
        config(['discovery.alerts.require_discount' => true]);
        $this->watch(1, ['max_price' => 200]);
        $ingestor = app(DiscoveryIngestor::class);
        $ingestor->ingest('retailer', $this->rows(80));
        $this->assertSame(1, DB::table('discovery_matches')->count());
        $this->assertSame(0, DB::table('notifications')->count());
        $offerId = DB::table('discovery_offers')->value('id');
        for ($day = 1; $day <= 7; $day++) {
            DB::table('discovery_samples')->insert(['offer_id' => $offerId, 'day' => now()->subDays($day)->toDateString(), 'price' => 100]);
        }
        $this->travel(1)->minutes();
        // A first qualifying discount alerts even if the feed price has not changed.
        $ingestor->ingest('retailer', $this->rows(80));
        $this->assertSame(1, DB::table('notifications')->count());
        $this->travel(61)->minutes();
        $ingestor->ingest('retailer', $this->rows(210));
        $this->travel(1)->seconds();
        $ingestor->ingest('retailer', $this->rows(80));
        // Losing and re-entering a feed match must not repeat the same alert.
        $this->assertSame(1, DB::table('notifications')->count());
        $this->travel(1)->seconds();
        $ingestor->ingest('retailer', $this->rows(70));
        $this->assertSame(2, DB::table('notifications')->count());
    }

    public function test_strict_policy_rejects_small_discounts_and_unsubscribed_products(): void
    {
        config(['discovery.alerts.require_discount' => true]);
        $watch = $this->watch(1, ['max_price' => 200]);
        $policy = app(DiscountAlertPolicy::class);
        $this->assertNull($policy->reason($watch, $this->rows(90)[0], array_fill(0, 7, 100), 'retailer'));
        $this->assertNull($policy->reason($watch, $this->rows(50)[0], array_fill(0, 6, 100), 'retailer'));
        $this->assertNotNull($policy->reason($watch, $this->rows(80)[0], array_fill(0, 7, 100), 'retailer'));
        $watch->update(['config' => ['keywords' => ['RAM']]]);
        $this->assertNull($policy->reason($watch, $this->rows(50)[0], array_fill(0, 7, 100), 'retailer'));
    }

    public function test_discovery_health_detects_stopped_polling_or_push_worker(): void
    {
        $this->getJson('/health/discovery')->assertStatus(503);
        Cache::put('discovery:status:retailer', ['healthy' => true, 'checked_at' => now()->toIso8601String()]);
        Cache::put('discovery:delivery:ntfy:heartbeat', now()->toIso8601String());
        $this->getJson('/health/discovery')->assertOk()->assertJsonPath('healthy', true);
        $this->travel(6)->minutes();
        $this->getJson('/health/discovery')->assertStatus(503)->assertJsonPath('push_worker_healthy', false);
    }

    public function test_enabling_strict_policy_cancels_pending_non_discount_alerts(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['mail' => ['enabled' => true]]];
        User::findOrFail(1)->update(['email' => 'alerts@example.test', 'settings' => ['notifications' => ['mail' => ['enabled' => true]]]]);
        $this->watch(1, ['max_price' => 100, 'channels' => ['app', 'mail']]);
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows(90));
        $this->assertSame(1, DB::table('alert_deliveries')->count());
        config(['discovery.alerts.require_discount' => true]);
        Http::fake();
        $this->assertSame(1, app(AlertDeliveryService::class)->deliverDue()['cancelled']);
        Http::assertNothingSent();
    }

    private function watch(int $user = 1, array $rules = ['max_price' => 100]): Watch
    {
        return Watch::create(['user_id' => $user, 'type' => 'product', 'name' => 'GPU', 'config' => ['keywords' => ['RTX']], 'rules' => $rules, 'is_active' => true]);
    }

    private function rows(float $price = 90, bool $available = true): array
    {
        return app(CatalogAdapter::class)->normalize(config('discovery.sources.retailer'), ['offers' => [[
            'sku' => 'sku-1:seller-1', 'title' => 'RTX graphics card', 'path' => '/rtx/p', 'price' => $price, 'available' => $available,
        ]]]);
    }

    public function test_retries_are_idempotent_and_expensive_or_unavailable_offers_disappear(): void
    {
        $this->watch();
        $ingestor = app(DiscoveryIngestor::class);
        $this->assertSame(1, $ingestor->ingest('retailer', $this->rows()));
        $ingestor->ingest('retailer', $this->rows());
        $this->assertSame(1, DB::table('discovery_offers')->count());
        $this->assertSame(1, DB::table('discovery_samples')->count());
        $this->assertSame(1, DB::table('discovery_matches')->count());
        $this->assertSame(1, DB::table('notifications')->count());
        $ingestor->ingest('retailer', $this->rows(120));
        $this->assertSame(0, DB::table('discovery_matches')->count());
        $ingestor->ingest('retailer', $this->rows(80, false));
        $this->assertSame(0, DB::table('discovery_matches')->count());
    }

    public function test_inbox_is_owned_expires_and_rechecks_edited_rules(): void
    {
        $watch = $this->watch();
        $this->watch(2);
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows());
        Sanctum::actingAs(User::findOrFail(1), ['watches:read']);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(1, 'data');
        $watch->update(['rules' => ['max_price' => 50]]);
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(0, 'data');
        $watch->update(['rules' => ['max_price' => 100]]);
        $this->travel(31)->minutes();
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_old_and_replayed_observations_cannot_rewind_price_or_extend_expiry(): void
    {
        $this->watch();
        $ingestor = app(DiscoveryIngestor::class);
        $observed = CarbonImmutable::now()->subMinutes(2);
        $ingestor->ingest('retailer', $this->rows(90), $observed);
        $expiry = DB::table('discovery_matches')->value('expires_at');
        $ingestor->ingest('retailer', $this->rows(50), $observed->subMinute());
        $ingestor->ingest('retailer', $this->rows(90), $observed);
        $this->assertEquals(90, DB::table('discovery_offers')->value('price'));
        $this->assertSame($expiry, DB::table('discovery_matches')->value('expires_at'));
        $this->assertSame(1, DB::table('notifications')->count());
        $ingestor->ingest('retailer', $this->rows(95), $observed->addMinute());
        $this->assertEquals(95, DB::table('discovery_offers')->value('price'));
    }

    public function test_stale_and_future_observations_are_rejected_before_persistence(): void
    {
        foreach ([CarbonImmutable::now()->subMinutes(31), CarbonImmutable::now()->addMinutes(2)] as $observed) {
            try {
                app(DiscoveryIngestor::class)->ingest('retailer', $this->rows(), $observed);
                $this->fail('Invalid observation time accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('observed_at', $e->errors());
            }
        }
        $this->assertSame(0, DB::table('discovery_offers')->count());
    }

    public function test_keyword_modes_exclusions_and_preferred_stores(): void
    {
        $watch = $this->watch();
        $watch->config = ['keywords' => ['RTX', 'graphics'], 'keyword_mode' => 'all', 'exclude_keywords' => ['used']];
        $matcher = app(DealMatcher::class);
        $row = $this->rows()[0];
        $this->assertNotNull($matcher->reason($watch, $row, [], 'retailer'));
        $row['title'] = 'RTX used graphics card';
        $this->assertNull($matcher->reason($watch, $row, [], 'retailer'));
        $row['title'] = 'RTX card';
        $this->assertNull($matcher->reason($watch, $row, [], 'retailer'));
        $watch->config = ['keywords' => ['RTX', 'graphics'], 'keyword_mode' => 'any'];
        $this->assertNotNull($matcher->reason($watch, $row, [], 'retailer'));
        $watch->rules = ['max_price' => 100, 'store_allowlist' => ['another-retailer']];
        $this->assertNull($matcher->reason($watch, $row, [], 'retailer'));
    }

    public function test_watch_api_validates_discovery_controls(): void
    {
        Sanctum::actingAs(User::findOrFail(1), ['watches:write']);
        $this->postJson('/api/v1/watches', [
            'type' => 'product', 'name' => 'GPU',
            'config' => ['keywords' => [123], 'keyword_mode' => 'unknown'],
            'rules' => ['max_price' => -1, 'min_pct_below_30d' => 110, 'cooldown_minutes' => -1],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'config.keywords.0', 'config.keyword_mode', 'rules.max_price', 'rules.min_pct_below_30d', 'rules.cooldown_minutes',
        ]);
        $this->postJson('/api/v1/watches', [
            'type' => 'product', 'name' => 'GPU',
            'config' => ['keywords' => ['RTX'], 'keyword_mode' => 'all', 'exclude_keywords' => ['used'], 'urls' => ['https://store.example/rtx/p']],
            'rules' => ['max_price' => 100, 'store_allowlist' => ['retailer']],
        ])->assertCreated()->assertJsonPath('data.config.keyword_mode', 'all')->assertJsonPath('data.config.urls.0', 'https://store.example/rtx/p');
    }

    public function test_late_observation_uses_its_original_day_and_expiry(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-28 00:05:00'));
        $this->watch();
        $observed = CarbonImmutable::parse('2026-10-27 23:55:00');
        app(DiscoveryIngestor::class)->ingest('retailer', $this->rows(), $observed);
        $this->assertSame('2026-10-27', DB::table('discovery_samples')->value('day'));
        $expiry = CarbonImmutable::parse(DB::table('discovery_matches')->value('expires_at'));
        $this->assertSame('2026-10-28 00:25:00', $expiry->format('Y-m-d H:i:s'));
        $data = json_decode(DB::table('notifications')->value('data'), true);
        $this->assertSame($observed->toIso8601String(), $data['observed_at']);
    }

    public function test_inbox_batches_history_queries_instead_of_querying_every_card(): void
    {
        $this->watch();
        $rows = [];
        for ($i = 0; $i < 20; $i++) {
            $row = $this->rows()[0];
            $row['sku'] = 'sku-'.$i;
            $rows[] = $row;
        }
        app(DiscoveryIngestor::class)->ingest('retailer', $rows);
        Sanctum::actingAs(User::findOrFail(1), ['watches:read']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/deals')->assertOk()->assertJsonCount(20, 'data');
        $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'discovery_samples'));
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
    }

    public function test_further_drops_alert_only_after_watch_cooldown(): void
    {
        $this->watch();
        $ingestor = app(DiscoveryIngestor::class);
        $ingestor->ingest('retailer', $this->rows());
        $ingestor->ingest('retailer', $this->rows(80));
        $this->assertSame(1, DB::table('notifications')->count());
        $this->travel(61)->minutes();
        $ingestor->ingest('retailer', $this->rows(70));
        $this->assertSame(2, DB::table('notifications')->count());
    }

    public function test_historical_discount_needs_seven_days_and_uses_even_median(): void
    {
        $watch = $this->watch(1, ['min_pct_below_30d' => 10]);
        $matcher = app(DealMatcher::class);
        $row = $this->rows()[0];
        $this->assertNull($matcher->reason($watch, $row, [100, 100], 'retailer'));
        $this->assertNotNull($matcher->reason($watch, $row, array_fill(0, 7, 110), 'retailer'));
        $this->assertNull($matcher->reason($watch, $row, [50, 50, 50, 50, 100, 100, 100, 100], 'retailer'));
        $watch->config = [];
        $this->assertNull($matcher->reason($watch, $row, array_fill(0, 7, 110), 'retailer'));
    }

    public function test_webhook_authentication_replay_window_and_source_binding(): void
    {
        config(['discovery.webhook_secret' => 'test-secret']);
        $body = json_encode(['observed_at' => now()->toIso8601String(), 'offers' => [['sku' => 'sku', 'title' => 'RTX', 'path' => '/rtx/p', 'price' => 90, 'available' => true]]]);
        $send = function (int $timestamp, string $signedSource = 'retailer') use ($body) {
            return $this->call('POST', '/api/v1/discovery/retailer/events', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_DISCOVERY_TIMESTAMP' => (string) $timestamp,
                'HTTP_X_DISCOVERY_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$signedSource.'.'.$body, 'test-secret'),
            ], $body);
        };
        $this->postJson('/api/v1/discovery/retailer/events', [])->assertUnauthorized();
        $send(time() - 301)->assertUnauthorized();
        $send(time(), 'another-store')->assertUnauthorized();
        $send(time())->assertOk()->assertJsonPath('accepted', 1);
    }

    public function test_vtex_preserves_seller_identity_and_uses_current_price(): void
    {
        $rows = app(CatalogAdapter::class)->normalize(['driver' => 'vtex', 'origin' => 'https://store.example'], [[
            'productName' => 'RTX', 'linkText' => 'rtx', 'items' => [[
                'itemId' => '123', 'sellers' => [
                    ['sellerId' => 'one', 'commertialOffer' => ['Price' => 90, 'ListPrice' => 999, 'AvailableQuantity' => 2]],
                    ['sellerId' => 'two', 'commertialOffer' => ['Price' => 0, 'AvailableQuantity' => 0]],
                ],
            ]],
        ]]);
        $this->assertSame('123:one', $rows[0]['sku']);
        $this->assertSame('123:two', $rows[1]['sku']);
        $this->assertSame(90, $rows[0]['price']);
        $this->assertSame('https://store.example/rtx/p', $rows[0]['url']);
        $this->assertFalse($rows[1]['available']);
        $this->watch();
        app(DiscoveryIngestor::class)->ingest('retailer', [$rows[1]]);
        $this->assertSame(0, DB::table('discovery_samples')->count());
    }

    public function test_missing_feed_envelope_does_not_count_as_a_successful_empty_catalog(): void
    {
        config(['discovery.sources.retailer.endpoint' => 'https://store.example/catalog']);
        Http::fake(['*' => Http::response(['error' => 'upstream failure'], 200)]);
        $this->artisan('discovery:poll')->assertFailed();
        $this->assertFalse(Cache::get('discovery:status:retailer')['healthy']);
        $this->assertSame(0, DB::table('discovery_offers')->count());
    }

    public function test_explicit_empty_catalog_is_accepted(): void
    {
        $this->assertSame([], app(CatalogAdapter::class)->normalize(config('discovery.sources.retailer'), ['offers' => []]));
    }

    public function test_catalog_rejects_redirects_query_strings_and_traversal(): void
    {
        foreach (['//evil.example/p', '/product?affiliate=1', '/product#tag', '/../secret', '/%2f%2fevil'] as $path) {
            try {
                app(CatalogAdapter::class)->normalize(config('discovery.sources.retailer'), ['offers' => [['sku' => 's', 'title' => 't', 'path' => $path, 'price' => 10, 'available' => true]]]);
                $this->fail('Unsafe catalog path accepted');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('catalog path', $e->getMessage());
            }
        }
    }

    public function test_polling_is_bounded_and_failure_backoff_is_visible(): void
    {
        config(['discovery.sources.retailer.endpoint' => 'https://store.example/catalog']);
        Http::fake(['*' => Http::response('blocked', 429)]);
        $this->artisan('discovery:poll')->assertFailed();
        $this->assertFalse(Cache::get('discovery:status:retailer')['healthy']);
        $this->assertSame('HTTP 429', Cache::get('discovery:status:retailer')['error']);
        $this->artisan('discovery:poll')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_refused_optional_store_is_recorded_without_failing_the_run(): void
    {
        config(['discovery.sources' => ['retailer' => array_merge(config('discovery.sources.retailer'), [
            'endpoint' => 'https://store.example/catalog', 'optional' => true,
        ])]]);
        Http::fake(['*' => Http::response('blocked', 403)]);
        $this->artisan('discovery:poll')->assertSuccessful();
        $this->assertSame('HTTP 403', Cache::get('discovery:status:retailer')['error']);
    }

    public function test_polling_identifies_the_app_user_agent(): void
    {
        // Retail WAFs (verified against ibyte.com.br) reject Guzzle's default agent with 403.
        config(['discovery.sources.retailer.endpoint' => 'https://store.example/catalog']);
        Http::fake(['*' => Http::response(['offers' => []])]);
        $this->artisan('discovery:poll')->assertSuccessful();
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', config('app.name').'/'.config('app.version', 'dev')));
    }

    public function test_discovery_alert_is_database_only_when_fcm_is_disabled(): void
    {
        SettingsHelper::$settings = null; // App-level fcm service not enabled.
        $notification = new DiscoveryDealNotification(['title' => 'RTX', 'price' => 90, 'url' => 'https://store.example/rtx/p'], 'Within your target', 1);
        $this->assertSame(['database'], $notification->via(User::findOrFail(1)));
    }

    public function test_discovery_alert_pushes_to_fcm_when_the_service_is_enabled(): void
    {
        (require database_path('migrations/2026_10_18_000000_create_devices_table.php'))->up();
        Device::create(['user_id' => 1, 'fcm_token' => 'tok-1', 'platform' => 'android', 'device_id' => 'dev-1']);
        SettingsHelper::$settings = ['notification_services' => ['fcm' => ['enabled' => true]]];

        $sent = [];
        $this->app->instance(FcmService::class, new FcmService(['project_id' => 'test-project', 'client_email' => 'test@example.test', 'private_key' => 'test-key'], function ($endpoint, $payload) use (&$sent) {
            $sent[] = $payload;

            return ['name' => 'projects/test-project/messages/test'];
        }));

        try {
            $this->watch();
            $this->assertSame(1, app(DiscoveryIngestor::class)->ingest('retailer', $this->rows()));

            $this->assertCount(1, $sent, 'a single push should be delivered to the registered device');
            $this->assertSame('tok-1', $sent[0]['message']['token']);
            $this->assertStringStartsWith('Oferta encontrada:', $sent[0]['message']['notification']['title']);
            $this->assertSame('https://store.example/rtx/p', $sent[0]['message']['data']['url']);
            $this->assertSame('1', (string) $sent[0]['message']['data']['watch_id']);
            // The database inbox is still written alongside the push.
            $this->assertSame(1, DB::table('notifications')->count());
        } finally {
            SettingsHelper::$settings = null;
        }
    }
}
