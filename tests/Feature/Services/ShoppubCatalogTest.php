<?php

namespace Tests\Feature\Services;

use App\Services\Discovery\CatalogAdapter;
use InvalidArgumentException;
use Tests\TestCase;

class ShoppubCatalogTest extends TestCase
{
    private const array SOURCE = ['driver' => 'shoppub', 'origin' => 'https://www.oficinadosbits.com.br'];

    public function test_products_take_the_pix_price_from_their_card(): void
    {
        $products = json_encode([
            ['id' => '10', 'name' => 'Placa de Vídeo RTX 5060', 'price' => '1111.10', 'brand' => 'Diversos', 'available' => true,
                'images' => ['https://cdn.shoppub.io/a.png'], 'url' => 'https://www.oficinadosbits.com.br/produto/rtx-5060/'],
            ['id' => '11', 'name' => 'Placa de Vídeo RTX 5080', 'price' => '8888.78', 'brand' => 'Gigabyte', 'available' => false,
                'images' => [], 'url' => 'https://www.oficinadosbits.com.br/produto/rtx-5080/'],
        ]);
        $html = '<script>Array.prototype.push.apply(window.Shoppub.currentProductList, '.$products.');</script>'
            .'<div id="js-product_price__list_1"><b>12x </b><strong>R$92,59</strong><span>ou <b>R$999,99</b> no PIX</span>'
            .'<button data-id="10">Adicionar</button></div>'
            .'<div id="js-product_price__list_2"><button data-id="11">Avise-me</button></div>';

        [$inStock, $soldOut] = app(CatalogAdapter::class)->normalize(self::SOURCE, ['html' => $html]);

        $this->assertSame(999.99, $inStock['price']);
        $this->assertSame('12x de R$ 92,59', $inStock['installments']);
        $this->assertSame('https://www.oficinadosbits.com.br/produto/rtx-5060/', $inStock['url']);
        $this->assertNull($inStock['brand']);
        $this->assertTrue($inStock['available']);
        $this->assertFalse($soldOut['available']);
    }

    public function test_a_page_without_the_product_list_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(CatalogAdapter::class)->normalize(self::SOURCE, ['html' => '<html><body>Manutenção</body></html>']);
    }
}
