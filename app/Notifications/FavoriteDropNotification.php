<?php

namespace App\Notifications;

use App\Enums\NotificationMethods;
use App\Models\CatalogProduct;
use App\Models\User;
use App\Services\Helpers\NotificationsHelper;
use App\Support\Brl;
use Illuminate\Notifications\Notification;

/** The inbox and app push copy of a favorite alert. FavoriteAlerts queues the phone copies. */
class FavoriteDropNotification extends Notification
{
    public function __construct(private CatalogProduct $product) {}

    /** @return array<int, string> */
    public function via(User $notifiable): array
    {
        return NotificationsHelper::isEnabled(NotificationMethods::Fcm)
            ? ['database', NotificationMethods::Fcm->getChannel()] : ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        $store = config('comparator.stores.'.$this->product->best_store.'.name', $this->product->best_store);

        return [
            'title' => 'Queda forte: '.$this->product->title,
            'body' => sprintf('%s na %s, %s%% abaixo do preço mediano de 30 dias (%s). Frete não incluído.',
                Brl::format($this->product->best_price), $store,
                number_format($this->product->drop_percent, 0), Brl::format($this->product->median_price)),
            'url' => route('site.product', $this->product),
            'price' => $this->product->best_price,
            'product_id' => $this->product->id,
        ];
    }

    /** @return array<string, mixed> */
    public function toFcm(User $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => $data['title'], 'body' => $data['body'],
            'data' => ['type' => 'favorite_drop', 'url' => $data['url'], 'product_id' => (string) $data['product_id']],
        ];
    }
}
