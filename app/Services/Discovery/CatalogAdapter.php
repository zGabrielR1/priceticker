<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class CatalogAdapter
{
    public function normalize(array $source, array $payload): array
    {
        $driver = $source['driver'] ?? '';
        if (! in_array($driver, ['vtex', 'json', 'kabum'], true)) {
            throw new InvalidArgumentException('Unknown discovery source driver.');
        }
        if ($driver === 'vtex') {
            if (! array_is_list($payload)) {
                throw new InvalidArgumentException('Expected a VTEX catalog array.');
            }
            $rows = [];
            foreach ($payload as $product) {
                // One malformed listing must not reject the whole catalog page.
                if (! $this->isCatalogPath('/'.($product['linkText'] ?? '').'/p')) {
                    continue;
                }
                foreach ($product['items'] ?? [] as $sku) {
                    foreach ($sku['sellers'] ?? [] as $seller) {
                        $offer = $seller['commertialOffer'] ?? [];
                        $installments = $this->vtexInstallments($offer['Installments'] ?? []);
                        $rows[] = [
                            'sku' => ($sku['itemId'] ?? '').':'.($seller['sellerId'] ?? ''),
                            'title' => mb_substr((string) ($product['productName'] ?? ''), 0, 255),
                            // Build a retailer URL from its catalog identity, never an affiliate redirect.
                            'path' => '/'.($product['linkText'] ?? '').'/p',
                            'price' => $offer['Price'] ?? 0,
                            'available' => ($offer['AvailableQuantity'] ?? 0) > 0 && ($offer['Price'] ?? 0) > 0,
                            'image' => $sku['images'][0]['imageUrl'] ?? null,
                            'brand' => $product['brand'] ?? null,
                            'ean' => $sku['ean'] ?? null,
                            'seller' => $seller['sellerName'] ?? null,
                            'installments' => $installments,
                        ];
                    }
                }
            }
        } elseif ($driver === 'kabum') {
            $rows = $this->kabumRows($payload);
        } else {
            $rows = $payload['offers'] ?? null;
        }
        Validator::make(['offers' => $rows], [
            'offers' => ['present', 'array', 'max:500'],
            'offers.*.sku' => ['required', 'string', 'max:160'],
            'offers.*.title' => ['required', 'string', 'max:255'],
            'offers.*.path' => ['required', 'string', 'max:2000'],
            'offers.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'offers.*.available' => ['required', 'boolean'],
        ])->validate();
        $origin = rtrim($source['origin'], '/');
        if (! preg_match('~^https://[a-z0-9.-]+$~i', $origin)) {
            throw new InvalidArgumentException('Source origin must be an HTTPS retailer hostname.');
        }
        foreach ($rows as &$row) {
            if ($row['available'] && (float) $row['price'] <= 0) {
                throw new InvalidArgumentException('An available offer must have a positive price.');
            }
            // Clean path contract: producers supply catalog paths, not arbitrary links.
            if (! $this->isCatalogPath($row['path'])) {
                throw new InvalidArgumentException('Expected a retailer catalog path without query or fragment.');
            }
            $row['url'] = $origin.$row['path'];
            if (isset($row['image']) && (! is_string($row['image']) || ! str_starts_with($row['image'], 'https://') || strlen($row['image']) > 2000)) {
                $row['image'] = null;
            }
        }

        return $rows;
    }

    private function isCatalogPath(string $path): bool
    {
        return preg_match('~^/[a-zA-Z0-9/_.+\-]+$~D', $path) === 1 && ! str_contains($path, '..') && ! str_starts_with($path, '//');
    }

    /** @return array<int, array<string, mixed>> */
    private function kabumRows(array $payload): array
    {
        if (! is_array($payload['data'] ?? null)) {
            throw new InvalidArgumentException('Expected a KaBuM catalog page.');
        }
        $rows = [];
        foreach ($payload['data'] as $product) {
            $item = $product['attributes'] ?? [];
            // price_with_discount is the PIX price; price is the card total.
            $price = (float) ($item['price_with_discount'] ?? 0) ?: (float) ($item['price'] ?? 0);
            if (empty($product['id']) || empty($item['title']) || ! empty($item['is_openbox'])) {
                continue;
            }
            $rows[] = [
                'sku' => (string) $product['id'],
                'title' => mb_substr((string) $item['title'], 0, 255),
                'path' => '/produto/'.(int) $product['id'],
                'price' => $price,
                'available' => ! empty($item['available']) && $price > 0,
                'image' => $item['photos']['g'][0] ?? $item['photos']['m'][0] ?? null,
                'brand' => $item['manufacturer']['name'] ?? null,
                'seller' => $item['marketplace']['seller_name'] ?? 'KaBuM!',
                'card_price' => $item['price'] ?? null,
                'installments' => $this->consistentInstallments($item['max_installment'] ?? null, $price),
            ];
        }

        return $rows;
    }

    /** Some sellers list a plan that adds up to less than the cash price. It is stale, so drop it. */
    private function consistentInstallments(mixed $plan, float $price): ?string
    {
        if (! is_string($plan) || ! preg_match('~^(\d+)x de R\$ ?([\d.]+,\d{2})$~', $plan, $match)) {
            return null;
        }

        return $match[1] * (float) str_replace(['.', ','], ['', '.'], $match[2]) >= $price * 0.98 ? $plan : null;
    }

    /** The longest interest-free plan, in the same words KaBuM uses. */
    private function vtexInstallments(array $options): ?string
    {
        $best = collect($options)->where('InterestRate', 0)->sortByDesc('NumberOfInstallments')->first();

        return $best && $best['NumberOfInstallments'] > 1
            ? $best['NumberOfInstallments'].'x de R$ '.number_format((float) $best['Value'], 2, ',', '.')
            : null;
    }
}
