<?php

namespace Tests\Unit\Services;

use App\Services\Comparator\HardwareClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HardwareClassifierTest extends TestCase
{
    #[DataProvider('categories')]
    public function test_only_the_component_itself_counts(string $title, string $searched, bool $accepted): void
    {
        $this->assertSame($accepted ? $searched : null, (new HardwareClassifier)->category($title, $searched));
    }

    public static function categories(): array
    {
        return [
            ['Placa de Vídeo Zotac RTX 5060 8GB', 'gpu', true],
            ['Suporte Para Placa De Vídeo Ntc R15 Preto', 'gpu', false],
            ['PC Gamer Completo i7 + Placa de Vídeo GT 1030', 'gpu', false],
            ['Processador AMD Ryzen 5 5500 AM4', 'processor', true],
            ['Cooler p/ Processador (CPU) - Noctua', 'processor', false],
            ['Placa-Mãe Get H610 LGA 1700, Suporte Intel 12ª a 14ª Geração', 'motherboard', true],
            ['Fonte Bluecase, 350W, ATX 12v, Com Cabo', 'psu', true],
            ['Case Hd Externo 3,5 Sata 1TB', 'ssd', false],
            ['Computador Intel Core i5, 8GB, SSD 480GB', 'ssd', false],
        ];
    }

    #[DataProvider('partNumbers')]
    public function test_part_number(string $title, ?string $expected): void
    {
        $this->assertSame($expected, (new HardwareClassifier)->partNumber($title));
    }

    public static function partNumbers(): array
    {
        return [
            ['Processador AMD Ryzen 5 5500 (AM4 - 3.6GHz) - 100-100000457BOX', '100100000457BOX'],
            ['Placa de vídeo Inno3D RTX 5070 - N50702-12D7-195064N', 'N5070212D7195064N'],
            ['Memória 16GB (2x8GB) DDR4 3200MHz PC4-25600 LGA1700', null],
            ['Placa de Vídeo Delta-RX580 8GB 256bits', null],
            ['Fonte 650W 80Plus Bronze 3000RPM', null],
        ];
    }

    public function test_specs(): void
    {
        $classifier = new HardwareClassifier;
        $this->assertSame(['maker' => 'NVIDIA', 'model' => 'RTX 5070 Ti', 'memory' => '16 GB'], $classifier->specs('Placa de Vídeo MSI GeForce RTX 5070 Ti 16GB GDDR7', 'gpu'));
        $this->assertSame(['maker' => 'Intel', 'family' => 'Core i5', 'socket' => 'LGA 1700'], $classifier->specs('Processador Intel I5-12400, LGA1700', 'processor'));
        $this->assertSame(['type' => 'SSD NVMe', 'capacity' => '1 TB'], $classifier->specs('SSD Kingston NV3 1TB, NVMe', 'ssd'));
    }
}
