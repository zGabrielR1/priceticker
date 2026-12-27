<?php

namespace App\Services\Discovery;

use App\Services\Comparator\HardwareClassifier;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Reads the product file a store publishes to its affiliates on Awin. The download
 * address carries the account's key, so no error raised here may contain it.
 */
class AwinFeed
{
    private const int MAX_BYTES = 300_000_000;

    private const int BATCH = 500;

    /** Prices the store has not updated for this long are not current. */
    private const int MAX_AGE_HOURS = 48;

    /** The names Awin uses for the same data in its classic and its Google-style files. */
    private const array COLUMNS = [
        'sku' => ['merchant_product_id', 'product_id', 'id', 'aw_product_id'],
        'title' => ['product_name', 'title'],
        'tracked' => ['aw_deep_link'],
        'link' => ['merchant_deep_link', 'deep_link', 'link'],
        'price' => ['search_price', 'price', 'store_price', 'display_price'],
        'sale_price' => ['sale_price'],
        'sale_dates' => ['sale_price_effective_date'],
        'currency' => ['currency'],
        'stock' => ['in_stock', 'availability', 'stock_status'],
        'image' => ['merchant_image_url', 'image_link', 'image_url', 'aw_image_url'],
        'brand' => ['brand_name', 'brand'],
        'ean' => ['ean', 'product_gtin', 'gtin', 'upc'],
        'mpn' => ['mpn'],
        'condition' => ['condition'],
        'updated' => ['last_updated'],
    ];

    public function __construct(private HardwareClassifier $classifier) {}

    /** Save the file and return its path. The caller deletes it. */
    public function download(string $url): string
    {
        if (! self::isAwin($url)) {
            throw new RuntimeException('The feed address must be an https address of awin.com.');
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'awin');
        try {
            $response = Http::withHeaders(['User-Agent' => config('app.name', 'PriceTicker').'/'.config('app.version', 'dev')])
                ->connectTimeout(15)->timeout(240)
                ->withOptions([
                    'sink' => $path,
                    'progress' => function (int|float $total, int|float $done): void {
                        if (max($total, $done) > self::MAX_BYTES) {
                            throw new RuntimeException('Too large');
                        }
                    },
                    'allow_redirects' => ['max' => 3, 'protocols' => ['https'], 'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri): void {
                        if (! self::isAwin((string) $uri)) {
                            throw new RuntimeException('Redirected elsewhere');
                        }
                    }],
                ])->get($url);
            $status = $response->status();
        } catch (Throwable $e) {
            @unlink($path);
            // The original message can quote the address, so it is not passed on.
            throw new RuntimeException('Feed download failed: '.class_basename($e));
        }
        if ($status !== 200) {
            @unlink($path);
            throw new CatalogHttpException('Feed HTTP '.$status, $status);
        }

        return $path;
    }

    /**
     * The hardware in the file, a few hundred offers at a time.
     *
     * @return Generator<int, array<int, array<string, mixed>>>
     */
    public function batches(string $path, string $origin): Generator
    {
        $stream = $this->open($path);
        try {
            $header = (string) preg_replace('~^\xEF\xBB\xBF~', '', (string) fgets($stream));
            $delimiter = collect([',', ';', '|', "\t"])->sortByDesc(fn (string $mark): int => substr_count($header, $mark))->first();
            $names = array_map(fn (?string $name): string => strtolower(trim((string) $name)), str_getcsv(trim($header), $delimiter, '"', ''));
            $columns = $this->columns($names);
            $batch = [];
            while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                if (count($cells) !== count($names)) {
                    continue; // A broken line must not shift prices into other columns.
                }
                $offer = $this->offer($columns, $cells, $origin);
                if ($offer === null) {
                    continue;
                }
                $batch[] = $offer;
                if (count($batch) === self::BATCH) {
                    yield $batch;
                    $batch = [];
                }
            }
            if ($batch !== []) {
                yield $batch;
            }
        } finally {
            fclose($stream);
        }
    }

    /** @return resource */
    private function open(string $path)
    {
        $start = (string) file_get_contents($path, false, null, 0, 2);
        $stream = false;
        if ($start === 'PK') {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::RDONLY) === true) {
                $stream = $zip->getStreamIndex(0);
            }
        } else {
            $stream = fopen(($start === "\x1f\x8b" ? 'compress.zlib://' : '').$path, 'r');
        }

        return $stream ?: throw new RuntimeException('The feed file could not be opened.');
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, array<int, int>> Positions of each value, the preferred column first.
     */
    private function columns(array $names): array
    {
        $positions = array_flip($names);
        $columns = [];
        foreach (self::COLUMNS as $field => $aliases) {
            $known = array_filter($aliases, fn (string $alias): bool => isset($positions[$alias]));
            $columns[$field] = array_values(array_map(fn (string $alias): int => $positions[$alias], $known));
        }
        foreach (['sku', 'title', 'price'] as $needed) {
            if ($columns[$needed] === []) {
                throw new RuntimeException('The feed has no column for: '.$needed);
            }
        }
        if ($columns['tracked'] === [] && $columns['link'] === []) {
            throw new RuntimeException('The feed has no column for: link');
        }

        return $columns;
    }

    /**
     * @param  array<string, array<int, int>>  $columns
     * @param  array<int, ?string>  $cells
     * @return array<string, mixed>|null Null when the line is not a new component with a usable price.
     */
    private function offer(array $columns, array $cells, string $origin): ?array
    {
        $value = function (string $field) use ($columns, $cells): string {
            foreach ($columns[$field] as $position) {
                if (trim((string) $cells[$position]) !== '') {
                    return trim((string) $cells[$position]);
                }
            }

            return '';
        };
        $title = html_entity_decode($value('title'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $category = $this->classifier->anyCategory($title);
        if ($category === null || $value('sku') === '' || in_array(strtolower($value('condition')), ['used', 'refurbished', 'usado', 'recondicionado'], true)) {
            return null;
        }
        $currency = $value('currency') ?: (preg_match('~[A-Z]{3}~', $value('price'), $match) ? $match[0] : 'BRL');
        $url = $this->url($value('tracked'), $value('link'), $origin);
        if (strtoupper($currency) !== 'BRL' || $url === null || $this->isOld($value('updated'))) {
            return null;
        }
        $price = self::price($value('price'));
        $sale = $this->saleIsOn($value('sale_dates')) ? self::price($value('sale_price')) : 0.0;
        $price = $sale > 0 && $sale < $price ? $sale : $price;
        if ($price <= 0 || $price > 9_999_999) {
            return null;
        }
        $image = $value('image');

        return [
            'sku' => mb_substr($value('sku'), 0, 160), 'title' => mb_substr($title, 0, 255), 'category' => $category,
            'url' => $url, 'price' => $price, 'available' => $this->inStock($value('stock')),
            'image' => str_starts_with($image, 'https://') && strlen($image) <= 2000 ? $image : null,
            'brand' => $value('brand') ?: null, 'ean' => $value('ean') ?: null, 'mpn' => $value('mpn') ?: null,
        ];
    }

    /** Awin's own link when there is one, or the product page of the store itself. */
    private function url(string $tracked, string $link, string $origin): ?string
    {
        if (strlen($tracked) <= 2000 && preg_match('~^https://(?:www\.)?awin1\.com/~i', $tracked)) {
            return $tracked;
        }

        return strlen($link) <= 2000 && str_starts_with($link, rtrim($origin, '/').'/') ? $link : null;
    }

    /** Reads "1299.90", "1.299,90", "BRL1299.90" and "1299.90 BRL". */
    public static function price(string $text): float
    {
        $number = (string) preg_replace('~[^\d.,]~', '', $text);
        // The last mark is the decimal one, unless exactly three digits follow it.
        if (preg_match('~^(.*)[.,](\d{1,2}|\d{4,})$~', $number, $match)) {
            return (float) (preg_replace('~\D~', '', $match[1]).'.'.$match[2]);
        }

        return (float) preg_replace('~\D~', '', $number);
    }

    private function inStock(string $value): bool
    {
        // A file without stock data lists what the store sells now.
        return $value === '' || in_array(Str::of($value)->lower()->replace([' ', '-'], '_')->value(), ['1', 'yes', 'y', 'true', 'in_stock', 'instock', 'sim'], true)
            || (ctype_digit($value) && (int) $value > 0);
    }

    private function isOld(string $updated): bool
    {
        try {
            return $updated !== '' && CarbonImmutable::parse($updated)->lt(now()->subHours(self::MAX_AGE_HOURS));
        } catch (Throwable) {
            return false;
        }
    }

    private function saleIsOn(string $dates): bool
    {
        if ($dates === '') {
            return true;
        }
        try {
            [$from, $until] = array_map(CarbonImmutable::parse(...), explode('/', trim($dates, '/ '), 2));

            return now()->between($from, $until);
        } catch (Throwable) {
            return false;
        }
    }

    private static function isAwin(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https' && preg_match('~(?:^|\.)awin\.com$~i', (string) parse_url($url, PHP_URL_HOST)) === 1;
    }
}
