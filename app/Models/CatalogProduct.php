<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A hardware product that several stores can sell.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $category
 * @property ?string $brand
 * @property ?string $model What versions of different makers have in common.
 * @property ?string $model_slug
 * @property ?string $image_url
 * @property ?array<string, string> $specs
 * @property ?float $best_price
 * @property ?float $highest_price
 * @property ?string $best_store
 * @property int $stores_count
 * @property ?float $median_price
 * @property ?float $lowest_price
 * @property int $history_days
 * @property float $drop_percent
 * @property ?Carbon $best_checked_at When the store with the best price was last read.
 * @property ?Carbon $checked_at
 */
class CatalogProduct extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'best_price' => 'float',
            'highest_price' => 'float',
            'median_price' => 'float',
            'lowest_price' => 'float',
            'drop_percent' => 'float',
            'best_checked_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'product_id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** A discount is shown only against real, observed prices, never a store's list price. */
    public function hasTrustedDrop(): bool
    {
        return $this->history_days >= config()->integer('comparator.alerts.min_history_days') && $this->drop_percent >= 5;
    }

    public function storeSpread(): float
    {
        return $this->stores_count > 1 ? round((float) $this->highest_price - (float) $this->best_price, 2) : 0.0;
    }
}
