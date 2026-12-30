<?php

namespace App\Notifications;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Notifications\Channels\AlertEmailChannel;
use App\Notifications\Channels\AlertNtfyChannel;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Notifications\Notification;

class DiscoveryDealNotification extends Notification
{
    public function __construct(private array $offer, private string $reason, private int $watchId, private ?string $observedAt = null, private array $watchChannels = ['app']) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User && in_array('app', $this->watchChannels, true) && NotificationsHelper::isEnabled(NotificationMethods::Fcm)) {
            $channels[] = NotificationMethods::Fcm->getChannel();
        }

        if ($notifiable instanceof User && in_array('mail', $this->watchChannels, true)
            && NotificationsHelper::isEnabled(NotificationMethods::Mail)
            && NotificationsHelper::getUserEnabled($notifiable, NotificationMethods::Mail)) {
            $channels[] = AlertEmailChannel::class;
        }

        if ($notifiable instanceof User && in_array('ntfy', $this->watchChannels, true)
            && NotificationsHelper::isEnabled(NotificationMethods::Ntfy)
            && NotificationsHelper::getUserEnabled($notifiable, NotificationMethods::Ntfy)) {
            $channels[] = AlertNtfyChannel::class;
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->offer['url'],
            'price' => (float) $this->offer['price'],
            'watch_id' => $this->watchId,
            'observed_at' => $this->observedAt(),
        ];
    }

    public function toFcm(User $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            // FCM data values must be strings; keys mirror the inbox payload so
            // the mobile client can deep-link without a second contract.
            'data' => [
                'type' => 'discovery_deal',
                'watch_id' => (string) $this->watchId,
                'url' => (string) $this->offer['url'],
                'observed_at' => (string) $this->observedAt(),
            ],
        ];
    }

    private function title(): string
    {
        return 'Oferta encontrada: '.$this->offer['title'];
    }

    private function body(): string
    {
        return 'R$ '.number_format((float) $this->offer['price'], 2, ',', '.').' · '.$this->reason;
    }

    private function observedAt(): string
    {
        return $this->observedAt ?? now()->toIso8601String();
    }
}
