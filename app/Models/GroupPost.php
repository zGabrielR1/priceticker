<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the WhatsApp deals group was told about a product.
 *
 * @property ?int $product_id Null on the row that marks the greeting.
 * @property ?float $price The price last posted.
 * @property ?Carbon $posted_at
 * @property ?float $candidate_price A heavy drop still waiting for a later check.
 * @property ?Carbon $candidate_since
 */
class GroupPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'posted_at' => 'datetime',
            'candidate_price' => 'float',
            'candidate_since' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'product_id');
    }
}
