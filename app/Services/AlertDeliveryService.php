<?php

namespace App\Services;

use App\Enums\NotificationMethods;
use App\Models\Favorite;
use App\Models\User;
use App\Models\Watch;
use App\Notifications\Channels\NtfyChannel;
use App\Services\Discovery\DiscountAlertPolicy;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AlertDeliveryService
{
    public function enqueue(User $user, array $message, string $identity, ?int $watchId = null, string $channel = 'mail'): void
    {
        // Freeze the entire request so provider idempotency is stable across retries.
        $payload = [
            'from' => config('mail.from.name').' <'.config('mail.from.address').'>',
            'to' => [$user->email],
            'subject' => $message['title'],
            'text' => $message['body']."\n\n".$message['url']."\n\n".(isset($message['favorite_id'])
                ? 'Gerencie seus alertas em '.route('site.favorites') : 'Manage alerts in PriceTicker → Watches and your notification settings.'),
        ];
        if ($channel === 'ntfy') {
            $settings = NtfyChannel::getSettings($user);
            $payload = [
                'server_url' => $settings['server_url'],
                'message' => [
                    'topic' => $settings['topic'], 'title' => $message['title'],
                    'message' => $message['body'], 'click' => $message['url'],
                    'priority' => 3, 'tags' => ['moneybag'],
                ],
            ];
        }
        if ($channel === 'whatsapp') {
            // Keys and tokens are read when the message is sent, never stored here.
            $payload = [
                'phone' => WhatsAppClient::settings($user)['phone'],
                'message' => ['title' => $message['title'], 'body' => $message['body'], 'url' => $message['url']],
            ];
        }
        if (isset($message['favorite_id'], $message['price'])) {
            $payload['_favorite'] = ['id' => (int) $message['favorite_id'], 'price' => (float) $message['price']];
        }
        if ($watchId && isset($message['price'])) {
            $payload['_offer_price'] = (float) $message['price'];
        }
        DB::table('alert_deliveries')->insertOrIgnore([
            'user_id' => $user->id, 'watch_id' => $watchId, 'channel' => $channel, 'offer_url' => $watchId ? $message['url'] : null,
            'idempotency_key' => 'price-alert/'.hash('sha256', $user->id.':'.$channel.':'.$identity),
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function deliverDue(string $channel = 'mail'): array
    {
        $counts = ['accepted' => 0, 'retry' => 0, 'failed' => 0, 'cancelled' => 0];
        // Persistent outbox commits with the price observation. No network inside ingestion.
        $rows = DB::table('alert_deliveries')->where('channel', $channel)->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())->orderBy('id')->limit(50)->get();
        foreach ($rows as $row) {
            $lock = Cache::lock('alert-delivery:'.$row->id, 60);
            if (! $lock->get()) {
                continue;
            }
            try {
                $row = DB::table('alert_deliveries')->where('id', $row->id)->first();
                if (! $row || $row->status !== 'pending' || now()->lt($row->next_attempt_at)) {
                    continue;
                }
                $method = NotificationMethods::from($channel);
                $user = User::find($row->user_id);
                $watch = $row->watch_id ? Watch::find($row->watch_id) : null;
                if (! $user || ! NotificationsHelper::isEnabled($method)
                    || ! NotificationsHelper::getUserEnabled($user, $method)
                    || ($row->watch_id && (! $watch || ! $watch->is_active || $watch->user_id !== $user->id || ! in_array($channel, $watch->channels(), true)))) {
                    DB::table('alert_deliveries')->where('id', $row->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                    $counts['cancelled']++;

                    continue;
                }
                $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
                if ($watch && $row->offer_url) {
                    $offer = DB::table('discovery_offers')->where('url', $row->offer_url)->orderByDesc('observed_at')->first();
                    $history = $offer ? DB::table('discovery_samples')->where('offer_id', $offer->id)
                        ->where('day', '>=', now()->subDays(30)->toDateString())->where('day', '<', now()->toDateString())->pluck('price')->map(fn ($price) => (float) $price)->all() : [];
                    if (! $offer || (isset($payload['_offer_price']) && abs((float) $offer->price - $payload['_offer_price']) > 0.000001)
                        || now()->subMinutes(config('discovery.ttl_minutes'))->gt($offer->observed_at)
                        || ! array_key_exists($offer->source, config('discovery.sources', []))
                        || app(DiscountAlertPolicy::class)->reason($watch, (array) $offer, $history, $offer->source) === null) {
                        DB::table('alert_deliveries')->where('id', $row->id)->update(['status' => 'cancelled', 'last_error' => 'Offer no longer qualifies', 'updated_at' => now()]);
                        $counts['cancelled']++;

                        continue;
                    }
                }
                if (isset($payload['_favorite']) && ! $this->favoriteStillQualifies($payload['_favorite'])) {
                    DB::table('alert_deliveries')->where('id', $row->id)->update(['status' => 'cancelled', 'last_error' => 'Offer no longer qualifies', 'updated_at' => now()]);
                    $counts['cancelled']++;

                    continue;
                }
                // Resend remembers keys for 24h. Stop before that deduplication window closes.
                if (now()->subHours(23)->gte($row->created_at)) {
                    $this->failed($row->id, 'Retry window expired');
                    $counts['failed']++;

                    continue;
                }
                unset($payload['_offer_price'], $payload['_favorite']);
                $settings = $channel === 'ntfy' ? NtfyChannel::getSettings($user) : [];
                $destinationChanged = match ($channel) {
                    'ntfy' => $payload['message']['topic'] !== $settings['topic'] || $payload['server_url'] !== $settings['server_url'],
                    'whatsapp' => $payload['phone'] !== WhatsAppClient::settings($user)['phone'],
                    default => $payload['to'] !== [$user->email],
                };
                if ($destinationChanged) {
                    DB::table('alert_deliveries')->where('id', $row->id)->update(['status' => 'cancelled', 'last_error' => 'Destination changed', 'updated_at' => now()]);
                    $counts['cancelled']++;

                    continue;
                }
                $attempt = $row->attempts + 1;
                DB::table('alert_deliveries')->where('id', $row->id)->update(['attempts' => $attempt, 'updated_at' => now()]);
                $code = 0;
                $providerId = null;
                try {
                    if ($channel === 'whatsapp') {
                        ['code' => $code, 'id' => $providerId] = app(WhatsAppClient::class)->send($user, $payload['message']);
                    } elseif ($channel === 'ntfy') {
                        $request = Http::acceptJson()->timeout(15)->withoutRedirecting();
                        if (! empty($settings['username']) && ! empty($settings['password'])) {
                            $request = $request->withBasicAuth($settings['username'], $settings['password']);
                        }
                        $response = $request->post(rtrim($payload['server_url'], '/'), $payload['message']);
                    } else {
                        if (! config('services.resend.key')) {
                            throw new \RuntimeException('Resend is not configured');
                        }
                        $response = Http::withToken(config('services.resend.key'))->acceptJson()->timeout(15)->withoutRedirecting()
                            ->withHeaders(['Idempotency-Key' => $row->idempotency_key])
                            ->post('https://api.resend.com/emails', $payload);
                    }
                    if (isset($response)) {
                        $code = $response->status();
                        $providerId = $response->successful() ? $response->json('id') : null;
                    }
                    // Do not persist provider bodies: they can contain personal data.
                } catch (Throwable $e) {
                    $code = 0;
                } finally {
                    unset($response);
                }
                if (is_string($providerId) && $providerId !== '') {
                    DB::table('alert_deliveries')->where('id', $row->id)->update([
                        'status' => 'accepted', 'provider_id' => $providerId,
                        'accepted_at' => now(), 'last_error' => null, 'updated_at' => now(),
                    ]);
                    $counts['accepted']++;
                } elseif ($attempt < 6 && ($code === 0 || $code === 429 || $code === 409 || $code >= 500)) {
                    DB::table('alert_deliveries')->where('id', $row->id)->update([
                        'last_error' => $channel.' HTTP '.$code, 'next_attempt_at' => now()->addSeconds(min(3600, 60 * (2 ** ($attempt - 1)))), 'updated_at' => now(),
                    ]);
                    $counts['retry']++;
                } else {
                    $this->failed($row->id, $channel.' HTTP '.$code);
                    $counts['failed']++;
                }
            } finally {
                $lock->release();
            }
        }

        Cache::put('discovery:delivery:'.$channel.':heartbeat', now()->toIso8601String(), now()->addHour());

        return $counts;
    }

    /** @param array{id: int, price: float} $alert */
    private function favoriteStillQualifies(array $alert): bool
    {
        $favorite = Favorite::with('product')->find($alert['id']);

        return $favorite?->alerts_enabled === true && $favorite->product?->best_price !== null
            && $favorite->product->best_price <= $alert['price'] * 1.02;
    }

    private function failed(int $id, string $reason): void
    {
        DB::table('alert_deliveries')->where('id', $id)->update(['status' => 'failed', 'last_error' => $reason, 'updated_at' => now()]);
        Log::warning('Alert delivery failed', ['delivery_id' => $id, 'reason' => $reason]);
    }
}
