<?php

namespace Tests\Feature\Site;

use App\Models\CatalogProduct;
use App\Models\GroupPost;
use App\Services\Comparator\ProductCatalog;
use App\Services\Discovery\DiscoveryIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupOffersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        config([
            'discovery.sources' => require config_path('discovery-hardware.php'),
            'services.whatsapp_group.instance' => '1101',
            'services.whatsapp_group.token' => 'secret-token',
            'services.whatsapp_group.chat_id' => '120363000000000000@g.us',
        ]);
    }

    public function test_nothing_is_sent_until_the_group_is_configured(): void
    {
        config(['services.whatsapp_group.chat_id' => null]);
        $this->artisan('offers:post-group')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_the_group_is_greeted_once_and_gets_a_confirmed_drop_once(): void
    {
        Http::fake(['*' => Http::response(['idMessage' => 'ABC'])]);
        $this->productWithHistory(1000);

        $this->artisan('offers:post-group')->assertSuccessful();
        Http::assertSentCount(1);

        $this->price(700);
        $this->artisan('offers:post-group')->assertSuccessful();
        Http::assertSentCount(1);

        foreach ([1, 2] as $check) {
            $this->travel(30)->minutes();
            $this->price(700);
            $this->artisan('offers:post-group')->assertSuccessful();
        }
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => $request['chatId'] === '120363000000000000@g.us'
            && str_contains($request['message'], 'R$ 700,00'));
    }

    public function test_a_refused_message_is_tried_again(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 466)->push(['idMessage' => 'ABC'])]);
        $this->artisan('offers:post-group')->assertFailed();
        $this->assertSame(0, GroupPost::count());
        $this->artisan('offers:post-group')->assertSuccessful();
        $this->assertSame(1, GroupPost::count());
    }

    private function productWithHistory(float $price): void
    {
        $this->price($price);
        $offer = DB::table('discovery_offers')->value('id');
        for ($day = 1; $day <= 10; $day++) {
            DB::table('discovery_samples')->insert(['offer_id' => $offer, 'day' => now()->subDays($day)->toDateString(), 'price' => $price]);
        }
        app(ProductCatalog::class)->refresh([CatalogProduct::sole()->id]);
        $this->travel(1)->minutes();
    }

    private function price(float $price): void
    {
        app(DiscoveryIngestor::class)->ingest('kabum-processor', [[
            'sku' => '1', 'title' => 'Processador AMD Ryzen 5 5500, AM4 - 100-100000457BOX',
            'url' => 'https://store.example/p', 'price' => $price, 'available' => true,
        ]]);
    }
}
