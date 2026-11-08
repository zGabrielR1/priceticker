<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\DiscoveryDealNotification;
use App\Services\AlertDeliveryService;

class AlertNtfyChannel
{
    public function send(User $notifiable, DiscoveryDealNotification $notification): void
    {
        $data = $notification->toArray($notifiable);
        app(AlertDeliveryService::class)->enqueue(
            $notifiable, $data,
            $data['watch_id'].':'.$data['url'].':'.$data['observed_at'],
            $data['watch_id'], 'ntfy',
        );
    }
}
