<?php

namespace Tests\Feature\Site;

use App\Models\CatalogProduct;
use App\Services\Discovery\AwinFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class AwinFeedTest extends TestCase
{
    use RefreshDatabase;

    private const string ADDRESS = 'https://productdata.awin.com/datafeed/download/apikey/top-secret-key/format/csv/';

    private const string CLASSIC = "aw_deep_link,product_name,merchant_product_id,merchant_image_url,search_price,currency,brand_name,ean,in_stock,condition\n";

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Sleep::fake();
        Http::preventStrayRequests();
        config(['discovery.sources' => ['kabum-awin' => [
            'name' => 'KaBuM! (Awin)', 'store' => 'kabum', 'driver' => 'awin', 'origin' => 'https://www.kabum.com.br',
            'endpoint' => self::ADDRESS, 'interval_seconds' => 3600,
        ]]]);
    }

    public function test_only_new_hardware_in_reais_is_stored(): void
    {
        $this->serve(gzencode(self::CLASSIC
            .$this->line('1', 'SSD Husky, 480GB, SATA III - HSSD004480S', '429.99')
            .$this->line('2', 'Smart TV Samsung 55 4K', '2500.00')
            .$this->line('3', 'SSD Kingston 480GB', '99.00', condition: 'refurbished')
            .$this->line('4', 'SSD Kingston 960GB', '80.00', currency: 'USD')
            .$this->line('5', 'SSD Kingston 240GB', '200.00', stock: '0')
            ."broken,line\n"));
        $this->artisan('discovery:poll')->assertSuccessful();

        $this->assertSame(['1', '5'], DB::table('discovery_offers')->orderBy('sku')->pluck('sku')->all());
        $product = CatalogProduct::whereNotNull('best_price')->sole();
        $this->assertSame(['ssd', 429.99, 'kabum', '480 GB'], [$product->category, $product->best_price, $product->best_store, $product->specs['capacity']]);
        $this->assertStringStartsWith('https://www.awin1.com/', DB::table('discovery_offers')->where('sku', '1')->value('url'));
        $this->get(route('site.product', $product))->assertOk()->assertSee('Alguns links são de afiliado');
    }

    public function test_an_unchanged_file_does_not_count_as_a_new_check(): void
    {
        $this->serve(self::CLASSIC.$this->line('1', 'SSD Husky 480GB', '429.99'));
        $this->artisan('discovery:poll')->assertSuccessful();
        $seen = DB::table('discovery_offers')->value('observed_at');
        $this->travel(61)->minutes();
        $this->artisan('discovery:poll')->assertSuccessful();

        Http::assertSentCount(2);
        $this->assertSame($seen, DB::table('discovery_offers')->value('observed_at'));
        $this->assertTrue(Cache::get('discovery:status:kabum-awin')['healthy']);
    }

    public function test_a_zipped_google_style_file_with_a_sale(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('feed.csv', "\xEF\xBB\xBFid;title;link;price;sale_price;sale_price_effective_date;availability;mpn\n"
            .'1;"SSD Husky 480GB";https://www.kabum.com.br/produto/1;500.00 BRL;430.00 BRL;;in_stock;HSSD004480S'."\n"
            .'2;"SSD Husky 960GB";https://www.kabum.com.br/produto/2;800.00 BRL;1.00 BRL;2020-01-01T00:00Z/2020-01-02T00:00Z;in_stock;'."\n"
            .'3;"SSD Husky 240GB";https://elsewhere.example/3;300.00 BRL;;;in_stock;'."\n");
        $zip->close();

        $rows = iterator_to_array(app(AwinFeed::class)->batches($path, 'https://www.kabum.com.br'))[0];
        unlink($path);
        $this->assertSame(['1' => 430.0, '2' => 800.0], array_column($rows, 'price', 'sku'));
        $this->assertSame('HSSD004480S', $rows[0]['mpn']);
    }

    public function test_the_key_never_reaches_the_log_or_the_status(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('cURL error 28 for '.self::ADDRESS));
        $this->artisan('discovery:poll')->doesntExpectOutputToContain('top-secret-key')->assertFailed();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'top-secret-key'));
        $this->assertStringNotContainsString('top-secret-key', json_encode(Cache::get('discovery:status:kabum-awin')));
        $this->assertStringNotContainsString('top-secret-key', $this->getJson('/health/discovery')->content());
    }

    public function test_only_awin_addresses_are_read(): void
    {
        config(['discovery.sources.kabum-awin.endpoint' => 'https://awin.com.evil.example/feed']);
        $this->artisan('discovery:poll')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_the_file_replaces_direct_reading(): void
    {
        $this->assertArrayHasKey('kabum-gpu', require config_path('discovery-hardware.php'));
        $_ENV['AWIN_FEED_KABUM'] = $_SERVER['AWIN_FEED_KABUM'] = self::ADDRESS;
        try {
            $sources = require config_path('discovery-hardware.php');
        } finally {
            unset($_ENV['AWIN_FEED_KABUM'], $_SERVER['AWIN_FEED_KABUM']);
        }
        $this->assertSame(['kabum-awin'], array_keys(array_filter($sources, fn (array $source): bool => $source['store'] === 'kabum')));
    }

    #[DataProvider('prices')]
    public function test_price_formats(string $text, float $price): void
    {
        $this->assertSame($price, AwinFeed::price($text));
    }

    public static function prices(): array
    {
        return [
            ['1299.90', 1299.9], ['1.299,90', 1299.9], ['1,299.90', 1299.9], ['BRL429.99', 429.99], ['15.00 BRL', 15.0],
            ['1.299', 1299.0], ['1299', 1299.0], ['12.345.678', 12345678.0], ['', 0.0],
        ];
    }

    private function serve(string $body): void
    {
        Http::fake(['productdata.awin.com/*' => fn () => Http::response($body)]);
    }

    private function line(string $id, string $title, string $price, string $currency = 'BRL', string $stock = '1', string $condition = 'new'): string
    {
        return 'https://www.awin1.com/pclick.php?p='.$id.',"'.$title.'",'.$id.',https://images.example/'.$id.'.jpg,'.$price.','.$currency.',,,'.$stock.','.$condition."\n";
    }
}
