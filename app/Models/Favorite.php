<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $product_id
 * @property bool $alerts_enabled
 * @property int $min_drop_percent
 * @property ?float $candidate_price
 * @property ?Carbon $candidate_since
 * @property ?float $last_alert_price
 * @property ?Carbon $last_alerted_at
 * @property-read ?User $user
 * @property-read ?CatalogProduct $product
 */
class Favorite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'alerts_enabled' => 'boolean',
            'min_drop_percent' => 'integer',
            'candidate_price' => 'float',
            'candidate_since' => 'datetime',
            'last_alert_price' => 'float',
            'last_alerted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'product_id');
    }
}
