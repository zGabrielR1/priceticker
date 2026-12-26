<?php

namespace App\Services\Comparator;

use App\Enums\NotificationMethods;
use App\Models\CatalogProduct;
use App\Models\Favorite;
use App\Models\User;
use App\Notifications\FavoriteDropNotification;
use App\Services\AlertDeliveryService;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Support\Facades\DB;

/**
 * Tells users when a favorite falls heavily. A drop counts when the price is far under
 * the median of the last 30 days and a later check still sees it, so a routine change,
 * a slow slide or a store's pricing mistake stays quiet.
 */
class FavoriteAlerts
{
    public const array CHANNELS = [NotificationMethods::Whatsapp, NotificationMethods::Ntfy, NotificationMethods::Mail];

    public function __construct(private AlertDeliveryService $deliveries) {}

    /** @param array<int, int> $productIds */
    public function evaluate(array $productIds): int
    {
        $sent = 0;
        foreach (array_chunk($productIds, 500) as $ids) {
            $favorites = Favorite::query()->whereIn('product_id', $ids)->where('alerts_enabled', true)->with(['product', 'user'])->get();
            foreach ($favorites as $favorite) {
                $sent += $this->check($favorite) ? 1 : 0;
            }
        }

        return $sent;
    }

    public static function isHeavyDrop(CatalogProduct $product, int $percent): bool
    {
        $percent = max(config()->integer('comparator.alerts.min_drop_percent'), $percent);

        return $product->best_price > 0 && $product->median_price > 0
            && $product->history_days >= config()->integer('comparator.alerts.min_history_days')
            && $product->best_price <= $product->median_price * (1 - $percent / 100) + 0.000001;
    }

    private function check(Favorite $favorite): bool
    {
        $product = $favorite->product;
        $user = $favorite->user;
        if (! $product instanceof CatalogProduct || ! $user instanceof User) {
            return false;
        }
        if (! self::isHeavyDrop($product, $favorite->min_drop_percent)) {
            $rearm = $favorite->last_alerted_at?->lt(now()->subDays(config()->integer('comparator.alerts.rearm_days')));
            $favorite->fill(['candidate_price' => null, 'candidate_since' => null] + ($rearm ? ['last_alert_price' => null] : []));
            $favorite->isDirty() && $favorite->save();

            return false;
        }

        // Another store's check must not confirm this price: use the best offer's own time.
        $seenAt = $product->best_checked_at;
        if ($seenAt === null || $seenAt->lt(now()->subMinutes(config()->integer('comparator.alerts.max_offer_age_minutes')))) {
            return false;
        }

        $price = (float) $product->best_price;
        if ($favorite->last_alert_price !== null
            && $price > $favorite->last_alert_price * (1 - config()->integer('comparator.alerts.repeat_drop_percent') / 100)) {
            return false;
        }
        // The first sighting only starts the clock. A price that then moves up again
        // restarts it, because that lower price was never confirmed.
        if ($favorite->candidate_since === null || $price > (float) $favorite->candidate_price * 1.02) {
            $favorite->update(['candidate_price' => $price, 'candidate_since' => $seenAt]);

            return false;
        }
        if ($favorite->candidate_since->copy()->addMinutes(config()->integer('comparator.alerts.confirm_minutes'))->gt($seenAt)) {
            return false;
        }

        DB::transaction(function () use ($favorite, $product, $user, $price): void {
            $notification = new FavoriteDropNotification($product);
            $user->notify($notification);
            foreach (self::CHANNELS as $method) {
                if (NotificationsHelper::isEnabled($method) && NotificationsHelper::getUserEnabled($user, $method)) {
                    $this->deliveries->enqueue($user, $notification->toArray($user) + ['favorite_id' => $favorite->id],
                        'favorite:'.$favorite->id.':'.$price.':'.now()->toDateString(), null, $method->value);
                }
            }
            $favorite->update([
                'last_alert_price' => $price, 'last_alerted_at' => now(), 'candidate_price' => null, 'candidate_since' => null,
            ]);
        });

        return true;
    }
}
