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
            ['Nvme 4TB Corsair MP700 Pro, M.2 2280', 'ssd', true],
            ['HD Seagate 1TB Recondicionado', 'ssd', false],
        ];
    }

    #[DataProvider('storageTypes')]
    public function test_storage_type(string $title, string $type): void
    {
        $this->assertSame($type, (new HardwareClassifier)->specs($title, 'ssd')['type']);
    }

    public static function storageTypes(): array
    {
        return [
            ['SSD Husky, 480GB, SATA III, Leitura: 550 MB/s', 'SSD SATA'],
            ['SSD Kingston NV3, 1TB, M.2 2280', 'SSD NVMe'],
            ['SSD WD Green 480GB M.2 SATA', 'SSD SATA'],
            ['SSD Externo 500GB - USB 3.2/Type C', 'SSD externo'],
            ['HD Externo Seagate 1TB', 'HD externo'],
            ['HD WD Red Plus, 8TB, 3.5", SATA', 'HD'],
        ];
    }

    public function test_a_brand_has_one_spelling(): void
    {
        $classifier = new HardwareClassifier;
        $this->assertSame('Adata', $classifier->brand('SSD 480GB', 'A-DATA'));
        $this->assertSame('Synology', $classifier->brand('SSD 480GB', 'SYNOLOGY'));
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

    #[DataProvider('models')]
    public function test_model(string $title, string $category, ?string $model): void
    {
        $this->assertSame($model, (new HardwareClassifier)->model($title, $category));
    }

    public static function models(): array
    {
        return [
            ['Placa de Vídeo MSI GeForce RTX 5070 Ti 16GB GDDR7', 'gpu', 'RTX 5070 Ti'],
            ['Placa De Video Galax Geforce 5070 Ti 1-click Oc 2x, 16gb', 'gpu', 'RTX 5070 Ti'],
            ['Placa de Vídeo Zotac RTX 5060 Ti 8GB', 'gpu', 'RTX 5060 Ti 8 GB'],
            ['Placa de vídeo NVIDIA Quadro RTX PRO 4500 Blackwell 32GB', 'gpu', 'RTX PRO 4500'],
            ['Placa de Vídeo Radeon', 'gpu', null],
            ['Processador AMD Ryzen 7 7800X3D, AM5', 'processor', 'Ryzen 7 7800X3D'],
            ['Processador AMD Ryzen 5 PRO 5650G', 'processor', 'Ryzen 5 5650G'],
            ['Processador Intel Core i5 12400F LGA1700', 'processor', 'Core i5-12400F'],
            ['Processador Intel Core Ultra 7 265K', 'processor', 'Core Ultra 7 265K'],
            ['Processador Intel Xeon E5-2680 V4', 'processor', 'Xeon E5-2680-V4'],
            ['Processador Intel Core i5 12ª Geração', 'processor', null],
            ['Placa-Mãe Gigabyte B650M DS3H AM5', 'motherboard', 'B650'],
            ['Memória Kingston 08GB DDR4 Notebook', 'ram', 'DDR4 8 GB para notebook'],
            ['SSD Kingston DC600M 1.92TB SATA', 'ssd', 'SSD SATA 1,92 TB'],
            ['SSD Kingston NV3 1000GB NVMe', 'ssd', 'SSD NVMe 1 TB'],
            ['Fonte Corsair 650W 80 Plus Bronze', 'psu', '650 W 80 Plus Bronze'],
            ['Fonte Knup 500W', 'psu', '500 W sem selo informado'],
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
