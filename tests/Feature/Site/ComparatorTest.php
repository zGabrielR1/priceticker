<?php

namespace Tests\Feature\Site;

use App\Models\CatalogProduct;
use App\Models\Favorite;
use App\Models\User;
use App\Services\AlertDeliveryService;
use App\Services\Comparator\ProductCatalog;
use App\Services\Discovery\CatalogAdapter;
use App\Services\Discovery\DiscoveryIngestor;
use App\Services\Helpers\SettingsHelper;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComparatorTest extends TestCase
{
    use RefreshDatabase;

    private const string TITLE = 'Processador AMD Ryzen 5 5500, AM4 - 100-100000457BOX';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        config(['discovery.sources' => require config_path('discovery-hardware.php')]);
        SettingsHelper::$settings = ['notification_services' => ['whatsapp' => ['enabled' => true, 'driver' => 'callmebot']]];
        $this->user = User::factory()->create(['settings' => ['notifications' => ['whatsapp' => [
            'enabled' => true, 'phone' => '5511999999999', 'api_key' => 'secret-key-1',
        ]]]]);
    }

    protected function tearDown(): void
    {
        SettingsHelper::$settings = null;
        parent::tearDown();
    }

    public function test_the_same_part_number_joins_stores_and_a_different_brand_does_not(): void
    {
        $this->kabum(700);
        $this->waz(650, 'Processador AMD Ryzen 5 5500 (AM4) - 100-100000457BOX');
        $product = CatalogProduct::sole();
        $this->assertSame([2, 650.0, 700.0, 'waz'], [$product->stores_count, $product->best_price, $product->highest_price, $product->best_store]);

        $this->waz(500, 'Processador Intel Core i5 - 100-100000457BOX', 'other');
        $this->assertSame(2, CatalogProduct::count());
    }

    public function test_adapter_reads_kabum_and_drops_plans_below_the_cash_price(): void
    {
        $item = ['title' => self::TITLE, 'price' => 700, 'price_with_discount' => 630, 'available' => true, 'max_installment' => '10x de R$ 70,00', 'photos' => ['g' => ['https://images.example/1.jpg']]];
        $source = config('discovery.sources.kabum-processor');
        $rows = app(CatalogAdapter::class)->normalize($source, ['data' => [
            ['id' => 1, 'attributes' => $item],
            ['id' => 2, 'attributes' => ['max_installment' => '10x de R$ 50,00'] + $item],
            ['id' => 3, 'attributes' => ['is_openbox' => true] + $item],
        ]]);
        $this->assertSame([630.0, 630.0], array_column($rows, 'price'));
        $this->assertSame(['10x de R$ 70,00', null], array_column($rows, 'installments'));
        $this->assertSame('https://www.kabum.com.br/produto/1', $rows[0]['url']);
    }

    public function test_heavy_drop_alerts_only_after_a_second_check_and_never_twice(): void
    {
        $favorite = $this->favoriteWithHistory(1000);

        $this->kabum(790);
        $this->assertSame(0, DB::table('alert_deliveries')->count(), 'one sighting is not confirmed');
        $this->travel(30)->minutes();
        $this->kabum(790);
        $this->assertSame(1, DB::table('alert_deliveries')->where('channel', 'whatsapp')->count());
        $this->assertSame(1, $this->user->notifications()->count());
        $this->assertStringNotContainsString('secret-key-1', DB::table('alert_deliveries')->value('payload'));

        foreach ([790, 780, 900, 785] as $price) {
            $this->travel(30)->minutes();
            $this->kabum($price);
        }
        $this->assertSame(1, $this->user->notifications()->count(), 'small moves stay quiet');

        foreach ([700, 700] as $price) {
            $this->travel(30)->minutes();
            $this->kabum($price);
        }
        $this->assertSame(2, $this->user->notifications()->count(), 'a much lower price is news');
        $this->assertSame(700.0, $favorite->refresh()->last_alert_price);
    }

    public function test_momentary_small_and_unproven_drops_stay_quiet(): void
    {
        $this->favoriteWithHistory(1000);
        foreach ([500, 990, 500, 990, 850, 850, 850] as $price) {
            $this->travel(30)->minutes();
            $this->kabum($price);
        }
        DB::table('discovery_samples')->where('day', '<', now()->subDays(5)->toDateString())->delete();
        foreach ([400, 400, 400] as $price) {
            $this->travel(30)->minutes();
            $this->kabum($price);
        }
        $this->assertSame(0, $this->user->notifications()->count());
    }

    public function test_another_stores_check_does_not_confirm_a_price(): void
    {
        $this->favoriteWithHistory(1000);
        $this->kabum(700);
        $this->travel(30)->minutes();
        $this->waz(1000);
        $this->assertSame(0, $this->user->notifications()->count());
    }

    public function test_whatsapp_delivery_accepts_retries_and_cancels(): void
    {
        $this->alert();
        Http::fake(['api.callmebot.com/*' => Http::sequence()->push('down', 503)->push('<p>Message queued. You will receive it in a few seconds.</p>')]);
        $service = app(AlertDeliveryService::class);
        $this->assertSame(1, $service->deliverDue('whatsapp')['retry']);
        $this->travel(2)->minutes();
        $this->assertSame(1, $service->deliverDue('whatsapp')['accepted']);
        Http::assertSent(fn ($request): bool => $request['phone'] === '5511999999999' && str_contains($request['text'], 'Queda forte') && str_contains($request['text'], 'R$ 700,00'));

        // The price recovered before the next message left.
        DB::table('alert_deliveries')->update(['status' => 'pending']);
        CatalogProduct::query()->update(['best_price' => 990]);
        $this->assertSame(1, $service->deliverDue('whatsapp')['cancelled']);
        Http::assertSentCount(2);
    }

    public function test_a_wrong_callmebot_key_is_a_failure_even_with_http_200(): void
    {
        $this->alert();
        Http::fake(['*' => Http::response('<p>APIKey is invalid.</p>')]);
        $this->assertSame(1, app(AlertDeliveryService::class)->deliverDue('whatsapp')['failed']);
    }

    public function test_cloud_api_sends_the_approved_template_with_the_decrypted_token(): void
    {
        SettingsHelper::$settings = ['notification_services' => ['whatsapp' => [
            'enabled' => true, 'driver' => 'cloud', 'access_token' => encrypt('meta-token', false), 'phone_number_id' => '123',
        ]]];
        $this->alert();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->assertSame(1, app(AlertDeliveryService::class)->deliverDue('whatsapp')['accepted']);
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer meta-token')
            && $request['template']['name'] === 'queda_de_preco' && count($request['template']['components'][0]['parameters']) === 3);
    }

    public function test_public_pages(): void
    {
        $this->kabum(700);
        $this->waz(650);
        $product = CatalogProduct::sole();
        foreach (['/', '/categoria/processadores', '/categoria/processadores?maker[]=AMD&store[]=waz&max=660&ordem=menor-preco', route('site.product', $product), '/busca?q=ryzen5'] as $url) {
            $this->get($url)->assertOk()->assertSee('Ryzen 5 5500')->assertSee('R$ 650,00');
        }
        $this->get('/categoria/processadores?maker[]=Intel')->assertOk()->assertDontSee('Ryzen 5 5500');
        $this->get('/categoria/processadores?min[]=1&ordem[]=x&maker[a][b]=c')->assertOk();
        $this->get('/busca/sugestoes?q=RYZEN')->assertOk()->assertJsonPath('0.price', 'R$ 650,00');
        $this->get('/busca?q=%25')->assertOk()->assertDontSee('Ryzen 5 5500');
        foreach (['/ofertas', '/guias', '/guias/fonte'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/categoria/nada')->assertNotFound();
        $this->get('/guias/nada')->assertNotFound();
    }

    public function test_a_model_groups_the_versions_of_every_maker(): void
    {
        $this->ingest('waz-gpu', '1', 2500, 'Placa de Vídeo Zotac RTX 5060 8GB Twin Edge');
        $this->ingest('ibyte-gpu', '2', 2400, 'Placa de Vídeo Galax RTX 5060 8GB 1-Click');
        $this->ingest('waz-gpu', '3', 9000, 'Placa de Vídeo MSI RTX 5080 16GB Ventus');
        [$zotac, $galax, $msi] = CatalogProduct::orderBy('id')->get();
        $this->assertSame('rtx-5060', $zotac->model_slug);

        $this->get('/categoria/placas-de-video')->assertOk()->assertSee('2 modelos')->assertSee('Ver 2 versões')->assertSee('R$ 2.400,00')->assertDontSee('Zotac RTX 5060');
        $this->get('/categoria/placas-de-video?store[]=waz')->assertOk()->assertSee('R$ 2.500,00')->assertDontSee('R$ 2.400,00');
        $this->get('/categoria/placas-de-video?ver=produtos&q=twin')->assertOk()->assertSee('1 produto')->assertSee('Zotac RTX 5060')->assertDontSee('Galax RTX 5060');
        $this->get('/categoria/placas-de-video?ver[]=x&q[]=y&ordem=maior-preco')->assertOk();
        $this->get('/categoria/placas-de-video/rtx-5060')->assertOk()->assertSee('2 versões à venda, de 2 marcas')
            ->assertSeeInOrder(['Galax RTX 5060 8GB 1-Click', 'Zotac RTX 5060 8GB Twin Edge'])->assertDontSee('RTX 5080 16GB');
        $this->get('/categoria/placas-de-video/rtx-9999')->assertNotFound();
        $this->get('/categoria/processadores/rtx-5060')->assertNotFound();
        $this->get('/busca?q=rtx5060')->assertOk()->assertSee('Ver 2 versões');

        $this->get('/comparar?p='.$zotac->slug.','.$galax->slug)->assertOk()->assertSee('O mais barato hoje é')->assertDontSee($msi->title);
        foreach (['/comparar', '/comparar?p[]=x', '/comparar?p='.$zotac->slug] as $url) {
            $this->get($url)->assertOk()->assertSee('Escolha de 2 a 4 produtos');
        }
    }

    public function test_the_other_categories_open_on_products(): void
    {
        $this->ingest('waz-ssd', '1', 430, 'SSD Husky, 480GB, SATA III');
        $this->ingest('waz-ssd', '2', 440, 'SSD Kingston, 480GB, SATA III');
        $this->get('/categoria/armazenamento?capacity[]=480 GB')->assertOk()->assertSee('2 produtos')->assertSee('SSD Husky');
        $this->get('/categoria/armazenamento?ver=modelos')->assertOk()->assertSee('1 modelo')->assertSee('SSD SATA 480 GB');
    }

    public function test_guests_get_ready_pages_without_a_session(): void
    {
        config(['session.driver' => 'database']);
        $this->kabum(700);
        $url = route('site.product', CatalogProduct::sole());
        $first = $this->get($url)->assertOk()->assertDontSee('csrf-token')->assertDontSee('name="_token"', false);
        $this->assertSame([], $first->headers->getCookies());
        $this->assertSame(0, DB::table('sessions')->count());

        DB::enableQueryLog();
        $this->assertSame($first->content(), $this->get($url)->assertOk()->content());
        $this->assertSame([], DB::getQueryLog());
        $this->travel(6)->minutes();
        $this->get($url)->assertOk();
        $this->assertNotSame([], DB::getQueryLog());

        // Someone with a login never sees or fills the shared page.
        $this->actingAs($this->user)->get($url)->assertOk()->assertSee($this->user->name)->assertSee('csrf-token');
        $this->get('/guias')->assertOk()->assertSee($this->user->name);
        auth()->logout();
        $this->get('/guias')->assertOk()->assertDontSee($this->user->name);
    }

    public function test_visitors_with_a_session_skip_the_ready_pages(): void
    {
        $this->withCookie(config('session.cookie'), 'x')->get('/comparar')->assertOk()->assertCookie(config('session.cookie'));
        $this->get('/favoritos')->assertRedirect(route('filament.admin.auth.login'))->assertSessionHas('url.intended');
    }

    public function test_a_lock_left_by_another_server_does_not_stop_the_poll(): void
    {
        $poll = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'discovery:poll'));
        $this->assertStringContainsString((string) gethostname(), $poll->mutexName());
    }

    public function test_store_titles_are_escaped(): void
    {
        $this->kabum(700, 'Processador AMD Ryzen <script>alert(1)</script>');
        $this->get(route('site.product', CatalogProduct::sole()))->assertOk()->assertDontSee('<script>alert(1)', false);
    }

    public function test_favorites_need_a_login_and_belong_to_one_user(): void
    {
        $this->kabum(700);
        $product = CatalogProduct::sole();
        $this->get('/favoritos')->assertRedirect(route('filament.admin.auth.login'));
        $this->postJson(route('site.favorites.store', $product))->assertUnauthorized();

        $this->actingAs($this->user)->postJson(route('site.favorites.store', $product))->assertJson(['favorite' => true]);
        $this->patch(route('site.favorites.update', $product), ['min_drop_percent' => 30, 'alerts_enabled' => 0])->assertSessionHasNoErrors();
        $this->assertSame([30, false], [Favorite::sole()->min_drop_percent, Favorite::sole()->alerts_enabled]);
        $this->patch(route('site.favorites.update', $product), ['min_drop_percent' => 1, 'alerts_enabled' => 1])->assertSessionHasErrors('min_drop_percent');
        $this->get('/favoritos')->assertOk()->assertSee('Ryzen 5 5500')->assertDontSee('secret-key-1');

        $this->actingAs(User::factory()->create())->delete(route('site.favorites.destroy', $product));
        $this->assertSame(1, Favorite::count());
    }

    public function test_phone_settings_keep_the_key_and_other_preferences(): void
    {
        $this->user->update(['settings' => ['keep' => 'me'] + $this->user->settings]);
        $this->actingAs($this->user)->put(route('site.favorites.channels'), ['whatsapp' => 1, 'phone' => '+55 (21) 98888-7777', 'api_key' => '', 'ntfy' => 0])->assertSessionHasNoErrors();
        $settings = $this->user->refresh()->settings;
        $this->assertSame(['me', '5521988887777', 'secret-key-1'], [$settings['keep'], $settings['notifications']['whatsapp']['phone'], $settings['notifications']['whatsapp']['api_key']]);
        $this->put(route('site.favorites.channels'), ['whatsapp' => 1, 'phone' => '', 'ntfy' => 1, 'topic' => 'short'])->assertSessionHasErrors(['phone', 'topic']);

        Http::fake(['*' => Http::response('Message queued')]);
        $this->post(route('site.favorites.test'))->assertSessionMissing('error')->assertSessionHas('status');
        Http::assertSentCount(1);
    }

    public function test_poll_reads_pages_and_refreshes_favorites_outside_the_listing(): void
    {
        $this->favoriteWithHistory(1000);
        $this->travel(50)->minutes();
        config(['discovery.sources' => ['kabum-processor' => ['pages' => 2] + config('discovery.sources.kabum-processor')]]);
        $other = ['id' => 9, 'attributes' => ['title' => 'Processador Intel Core i5-12400', 'price' => 900, 'price_with_discount' => 900, 'available' => true]];
        Http::fake([
            '*/products/1' => Http::response(['id' => 1, 'attributes' => ['title' => self::TITLE, 'price' => 950, 'price_with_discount' => 950, 'available' => true]]),
            '*page_number=1*' => Http::response(['data' => [$other]]),
            '*page_number=2*' => Http::response(['data' => []]),
        ]);
        $this->artisan('discovery:poll')->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertSame(950.0, CatalogProduct::where('title', self::TITLE)->sole()->best_price);
    }

    public function test_health_needs_one_fresh_source_per_store(): void
    {
        Cache::put('discovery:delivery:ntfy:heartbeat', now()->toIso8601String());
        Cache::put('discovery:status:waz-gpu', ['healthy' => true, 'checked_at' => now()->toIso8601String()]);
        Cache::put('discovery:status:ibyte-gpu', ['healthy' => false, 'error' => 'HTTP 403', 'checked_at' => now()->toIso8601String()]);
        $this->getJson('/health/discovery')->assertStatus(503)->assertJsonPath('stores.ibyte.error', 'HTTP 403');
        // The optional stores stay silent here, and that is not an outage.
        Cache::put('discovery:status:ibyte-gpu', ['healthy' => true, 'checked_at' => now()->toIso8601String()]);
        $this->getJson('/health/discovery')->assertOk()->assertJsonPath('stores.americanas.fresh', 0);
    }

    public function test_the_footer_names_only_stores_with_prices(): void
    {
        $this->waz(650, self::TITLE);
        $this->get('/')->assertOk()->assertSee('Os preços vêm das lojas Waz e podem mudar');
    }

    public function test_old_products_get_the_new_specs(): void
    {
        $this->kabum(700);
        CatalogProduct::query()->update(['title' => 'SSD Externo 500GB USB-C', 'category' => 'ssd', 'brand' => 'A-DATA', 'specs' => ['type' => 'SSD SATA']]);
        (require database_path('migrations/2026_12_27_000000_reread_product_specs.php'))->up();
        $product = CatalogProduct::sole();
        $this->assertSame(['Adata', 'SSD externo', '500 GB'], [$product->brand, $product->specs['type'], $product->specs['capacity']]);
    }

    public function test_old_products_get_their_model(): void
    {
        $this->kabum(700);
        $migration = require database_path('migrations/2026_12_28_000000_add_model_to_catalog_products.php');
        $migration->down();
        $migration->up();
        $product = CatalogProduct::sole();
        $this->assertSame(['Ryzen 5 5500', 'ryzen-5-5500', 700.0], [$product->model, $product->model_slug, $product->best_price]);
    }

    private function alert(): void
    {
        $this->favoriteWithHistory(1000);
        $this->kabum(700);
        $this->travel(30)->minutes();
        $this->kabum(700);
    }

    private function favoriteWithHistory(float $price): Favorite
    {
        $this->kabum($price);
        $offer = DB::table('discovery_offers')->value('id');
        for ($day = 1; $day <= 10; $day++) {
            DB::table('discovery_samples')->insert(['offer_id' => $offer, 'day' => now()->subDays($day)->toDateString(), 'price' => $price]);
        }
        $product = CatalogProduct::sole();
        app(ProductCatalog::class)->refresh([$product->id]);
        $this->travel(1)->minutes();

        return Favorite::create(['user_id' => $this->user->id, 'product_id' => $product->id, 'min_drop_percent' => 20]);
    }

    private function kabum(float $price, string $title = self::TITLE): void
    {
        $this->ingest('kabum-processor', '1', $price, $title);
    }

    private function waz(float $price, string $title = self::TITLE, string $sku = '1:1'): void
    {
        $this->ingest('waz-processor', $sku, $price, $title);
    }

    private function ingest(string $source, string $sku, float $price, string $title): void
    {
        app(DiscoveryIngestor::class)->ingest($source, [[
            'sku' => $sku, 'title' => $title, 'url' => 'https://store.example/p', 'price' => $price, 'available' => true,
        ]]);
    }
}
